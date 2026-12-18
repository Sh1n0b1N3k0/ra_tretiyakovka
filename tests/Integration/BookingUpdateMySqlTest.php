<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Dto\BookingDto;
use Beta\Enplus\Booking\Exception\BookingValidationException;
use PDOException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\expectException;
use function Enplus\Tests\Unit\bookingController;
use function Enplus\Tests\Unit\createUpdateFixture;
use function Enplus\Tests\Unit\updateState;

function runConcurrentUpdates(int $bookingId, string $oldDate, string $newDate): void
{
    $workers = (int)(getenv('TEST_UPDATE_CONCURRENCY') ?: 100);
    $directory = sys_get_temp_dir() . '/enplus-update-' . bin2hex(random_bytes(8));
    assertTrue(mkdir($directory, 0700));
    $start = $directory . '/start';
    $children = [];

    try {
        for ($worker = 1; $worker <= $workers; $worker++) {
            $pid = pcntl_fork();
            assertTrue($pid !== -1);
            if ($pid === 0) {
                while (!file_exists($start)) {
                    usleep(5000);
                }
                try {
                    createMysqlConnection();
                    $date = $worker % 2 === 0 ? $oldDate : $newDate;
                    mysqlService()->update($bookingId, new BookingDto($date, $date, 1, 10, 10));
                    exit(0);
                } catch (\Throwable $exception) {
                    fwrite(STDERR, "Update worker {$worker}: {$exception->getMessage()}\n");
                    exit(2);
                }
            }
            $children[$pid] = $worker;
        }
        touch($start);
        foreach ($children as $pid => $worker) {
            pcntl_waitpid($pid, $status);
            assertTrue(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0, "Update worker {$worker} failed");
        }
        $children = [];
    } finally {
        foreach ($children as $pid => $worker) {
            pcntl_waitpid($pid, $status);
        }
        @unlink($start);
        @rmdir($directory);
    }
}

function runBookingUpdateIntegrationTests(): int
{
    $tests = [
        'MySQL owner update preserves identity and recalculates old/new stock' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            [$bookingId, $oldDate, $newDate] = createUpdateFixture($pdo);

            $response = bookingController(10)->updateAction($bookingId, $newDate, $newDate, 4);
            $state = updateState($pdo, $bookingId);

            assertSame($bookingId, $response['bookingId']);
            assertSame(1, $state['count']);
            assertSame(10, (int)$state['booking']['USER_ID']);
            assertSame(10, (int)$state['booking']['OWNER_ID']);
            assertSame($newDate, $state['booking']['DATE_FROM']);
            assertTrue($state['booking']['RETURN_DATE'] > $newDate);
            assertSame(0, (int)$pdo->query('SELECT RESERVED FROM b_enplus_card_stock WHERE STOCK_DATE = ' . $pdo->quote($oldDate))->fetchColumn());
            assertSame(4, (int)$pdo->query('SELECT RESERVED FROM b_enplus_card_stock WHERE STOCK_DATE = ' . $pdo->quote($newDate))->fetchColumn());
        },
        'MySQL partial shortage and D7 failure restore the exact old state' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            [$bookingId, $oldDate, $newDate] = createUpdateFixture($pdo);
            $pdo->exec('UPDATE b_enplus_card_stock SET RESERVED = 9, AVAILABLE = 1 WHERE STOCK_DATE = ' . $pdo->quote($newDate));
            $beforeBooking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();

            expectException(
                static fn(): array => bookingController(10)->updateAction($bookingId, $oldDate, $newDate, 2),
                BookingValidationException::class
            );
            assertSame($beforeBooking, $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch());

            $pdo2 = createMysqlConnection();
            resetMysqlSchema($pdo2);
            [$id2, , $target2] = createUpdateFixture($pdo2);
            $before2 = updateState($pdo2, $id2);
            $pdo2->exec('DROP TRIGGER IF EXISTS fail_update_task116');
            $pdo2->exec(
                "CREATE TRIGGER fail_update_task116 BEFORE UPDATE ON b_enplus_booking FOR EACH ROW
                 IF OLD.ID = {$id2} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced update failure'; END IF"
            );
            try {
                expectException(
                    static fn(): array => bookingController(10)->updateAction($id2, $target2, $target2, 4),
                    PDOException::class
                );
            } finally {
                $pdo2->exec('DROP TRIGGER IF EXISTS fail_update_task116');
            }
            assertSame($before2, updateState($pdo2, $id2));
        },
        '100 concurrent updates serialize reswaps without new bookings or oversell' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            [$bookingId, $oldDate, $newDate] = createUpdateFixture($pdo);

            runConcurrentUpdates($bookingId, $oldDate, $newDate);

            $pdo = createMysqlConnection();
            $state = updateState($pdo, $bookingId);
            assertSame(1, $state['count']);
            assertSame(1, (int)$state['booking']['CARD_QTY']);
            assertSame(1, (int)$pdo->query('SELECT SUM(RESERVED) FROM b_enplus_card_stock')->fetchColumn());
            assertSame(0, (int)$pdo->query(
                'SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE < 0 OR AVAILABLE <> TOTAL - RESERVED'
            )->fetchColumn());
            echo "LOAD update: processes=100 bookings=1 reserved_total=1 invariant_errors=0\n";
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking update MySQL: {$name}\n";
    }

    return count($tests);
}
