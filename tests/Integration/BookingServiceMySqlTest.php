<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\DI\ServiceLocator;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\expectException;
use function Enplus\Tests\fetchStock;
use function Enplus\Tests\insertStock;
use function Enplus\Tests\useConnection;

function createMysqlConnection(): \PDO
{
    $dsn = getenv('TEST_MYSQL_DSN');
    $user = getenv('TEST_MYSQL_USER') ?: 'root';
    $password = getenv('TEST_MYSQL_PASSWORD') ?: '';
    assertTrue(is_string($dsn) && $dsn !== '', 'TEST_MYSQL_DSN is required');
    assertTrue(
        preg_match('/(?:^|;)dbname=([^;]*test[^;]*)(?:;|$)/i', $dsn) === 1,
        'The integration test database name must contain "test"'
    );

    $pdo = new \PDO($dsn, $user, $password, [
        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        \PDO::ATTR_EMULATE_PREPARES => false,
        \PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
    ]);
    useConnection($pdo);

    return $pdo;
}

function resetMysqlSchema(\PDO $pdo): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $tables = [
        'b_enplus_event_log',
        'b_enplus_access_log',
        'b_enplus_closed_date',
        'b_enplus_card_stock',
        'b_enplus_booking',
    ];
    foreach ($tables as $table) {
        $pdo->exec("DROP TABLE IF EXISTS {$table}");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    $sql = file_get_contents(dirname(__DIR__, 2) . '/local/modules/enplus.booking/install/db/mysql/install.sql');
    assertTrue(is_string($sql), 'install.sql could not be read');
    $pdo->exec($sql);
}

function mysqlService(): BookingService
{
    $service = ServiceLocator::getInstance()->get(BookingService::class);
    assertTrue($service instanceof BookingService);

    return $service;
}

function mysqlBookingData(int $userId, int $quantity): array
{
    return [
        'USER_ID' => $userId,
        'OWNER_ID' => $userId,
        'DATE_FROM' => '2026-12-20',
        'DATE_TO' => '2026-12-20',
        'RETURN_DATE' => '2026-12-21',
        'CARD_QTY' => $quantity,
    ];
}

function runConcurrentCreates(\PDO $pdo): void
{
    resetMysqlSchema($pdo);
    insertStock($pdo, '2026-12-20', 25, 0, 25);
    $workers = (int)(getenv('TEST_CONCURRENCY') ?: 100);
    assertTrue($workers >= 25, 'TEST_CONCURRENCY must be at least 25');
    assertTrue(function_exists('pcntl_fork'), 'pcntl is required for the concurrency test');

    $barrierDirectory = sys_get_temp_dir() . '/enplus-task102-' . bin2hex(random_bytes(8));
    assertTrue(mkdir($barrierDirectory, 0700), 'Could not create the barrier directory');
    $startFile = $barrierDirectory . '/start';
    $children = [];

    try {
        for ($worker = 1; $worker <= $workers; $worker++) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                throw new \RuntimeException('pcntl_fork failed');
            }
            if ($pid === 0) {
                $deadline = microtime(true) + 30;
                while (!file_exists($startFile) && microtime(true) < $deadline) {
                    usleep(10000);
                }
                if (!file_exists($startFile)) {
                    exit(3);
                }

                try {
                    createMysqlConnection();
                    mysqlService()->create(mysqlBookingData($worker, 1));
                    exit(0);
                } catch (\DomainException) {
                    exit(0);
                } catch (\Throwable $exception) {
                    fwrite(STDERR, "Worker {$worker}: {$exception->getMessage()}\n");
                    exit(2);
                }
            }
            $children[$pid] = $worker;
        }

        usleep(300000);
        assertTrue(touch($startFile), 'Could not release the worker barrier');
        foreach ($children as $pid => $worker) {
            $waited = pcntl_waitpid($pid, $status);
            assertSame($pid, $waited, "Worker {$worker} was not reaped");
            assertTrue(pcntl_wifexited($status), "Worker {$worker} did not exit normally");
            assertSame(0, pcntl_wexitstatus($status), "Worker {$worker} failed");
        }
        $children = [];
    } finally {
        foreach ($children as $pid => $worker) {
            pcntl_waitpid($pid, $status);
        }
        @unlink($startFile);
        @rmdir($barrierDirectory);
    }

    $pdo = createMysqlConnection();
    $stock = fetchStock($pdo, '2026-12-20');
    assertSame(25, (int)$stock['TOTAL']);
    assertSame(25, (int)$stock['RESERVED']);
    assertSame(0, (int)$stock['AVAILABLE']);
    assertSame(25, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_booking')->fetchColumn());
    assertSame(25, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_event_log')->fetchColumn());
    assertSame(
        0,
        (int)$pdo->query(
            'SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE <> TOTAL - RESERVED OR AVAILABLE < 0'
        )->fetchColumn()
    );
}

function runIntegrationTests(): int
{
    $tests = [
        'MySQL rollback leaves no partial booking or stock changes' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-20', 5, 0, 5);
            insertStock($pdo, '2026-12-21', 3, 0, 3);
            $data = mysqlBookingData(10, 5);
            $data['DATE_TO'] = '2026-12-21';
            $data['RETURN_DATE'] = '2026-12-22';

            expectException(static fn(): int => mysqlService()->create($data), \DomainException::class);

            assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_booking')->fetchColumn());
            assertSame(5, (int)fetchStock($pdo, '2026-12-20')['AVAILABLE']);
            assertSame(0, (int)fetchStock($pdo, '2026-12-20')['RESERVED']);
            assertSame(3, (int)fetchStock($pdo, '2026-12-21')['AVAILABLE']);
        },
        'MySQL negative AVAILABLE rolls back an earlier UPDATE' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-20', 10, 2, 9);
            insertStock($pdo, '2026-12-21', 1, 2, 0);

            expectException(
                static fn() => mysqlService()->recalcStock('2026-12-20', '2026-12-21'),
                \DomainException::class
            );

            assertSame(9, (int)fetchStock($pdo, '2026-12-20')['AVAILABLE']);
            assertSame(0, (int)fetchStock($pdo, '2026-12-21')['AVAILABLE']);
        },
        '100 concurrent MySQL creates preserve AVAILABLE = TOTAL - RESERVED' => static function (): void {
            runConcurrentCreates(createMysqlConnection());
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK MySQL: {$name}\n";
    }

    return count($tests);
}
