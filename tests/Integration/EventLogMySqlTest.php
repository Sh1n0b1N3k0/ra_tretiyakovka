<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Model\EventLogTable;
use Beta\Enplus\Booking\Service\NsiService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\DI\ServiceLocator;
use DateTimeImmutable;
use DateTimeZone;
use PDOException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\expectException;
use function Enplus\Tests\insertStock;
use function Enplus\Tests\Unit\assertEventLogEntry;
use function Enplus\Tests\Unit\createEventBooking;
use function Enplus\Tests\Unit\eventBookingService;
use function Enplus\Tests\Unit\eventLogRows;
use function Enplus\Tests\Unit\eventLogService;
use function Enplus\Tests\Unit\exerciseEventLogLifecycle;

function runEventLogIntegrationTests(): int
{
    $tests = [
        'MySQL install/uninstall DDL creates the exact TIMESTAMP insert-only schema' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $root = dirname(__DIR__, 2);
            $columns = $pdo->query(
                "SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b_enplus_event_log'
                 ORDER BY ORDINAL_POSITION"
            )->fetchAll();
            assertSame([
                'ID', 'TIMESTAMP', 'ACTOR_ID', 'ACTOR_ROLE', 'ENTITY_TYPE',
                'ENTITY_ID', 'OPERATION', 'OLD_DATA', 'NEW_DATA',
            ], array_column($columns, 'COLUMN_NAME'));
            assertSame('datetime', $columns[1]['DATA_TYPE']);
            assertSame("enum('R1','R2','system')", $columns[3]['COLUMN_TYPE']);
            assertSame("enum('booking','stock')", $columns[4]['COLUMN_TYPE']);
            assertSame('json', $columns[7]['DATA_TYPE']);
            assertSame('json', $columns[8]['DATA_TYPE']);
            assertTrue(!in_array('LOG_TIME', array_column($columns, 'COLUMN_NAME'), true));

            $pdo->exec(file_get_contents($root . '/local/modules/enplus.booking/install/db/mysql/uninstall.sql'));
            assertSame(0, (int)$pdo->query(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b_enplus_event_log'"
            )->fetchColumn());
            $pdo->exec(file_get_contents($root . '/local/modules/enplus.booking/install/db/mysql/install.sql'));
            assertSame(1, (int)$pdo->query(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b_enplus_event_log'"
            )->fetchColumn());
        },
        'MySQL EventLogService preserves MSK, actor roles, JSON redaction and read-only guards' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            UserModel::$administrators = [100 => true, 200 => false];
            UserModel::$accessCodes = [];
            date_default_timezone_set('UTC');
            $before = time();

            eventLogService()->log('create', 'booking', 1, 200, [
                'password' => 'mysql-secret',
                'nested' => ['access_token' => 'mysql-token', 'safe' => 'Данные'],
            ], ['STATUS' => 'new']);
            eventLogService()->log('issue', 'booking', 1, 100, ['STATUS' => 'new'], ['STATUS' => 'issued']);
            eventLogService()->log('archive', 'booking', 1, 0, ['STATUS' => 'new'], ['STATUS' => 'archived']);

            $rows = eventLogRows($pdo);
            assertSame(['R1', 'R2', 'system'], array_column($rows, 'ACTOR_ROLE'));
            $timestamp = new DateTimeImmutable($rows[0]['TIMESTAMP'], new DateTimeZone('Europe/Moscow'));
            assertTrue($timestamp->getTimestamp() >= $before - 2 && $timestamp->getTimestamp() <= time() + 2);
            assertSame('Europe/Moscow', date_default_timezone_get());
            $old = json_decode($rows[0]['OLD_DATA'], true, 512, JSON_THROW_ON_ERROR);
            assertSame('[redacted]', $old['password']);
            assertSame('[redacted]', $old['nested']['access_token']);
            assertSame('Данные', $old['nested']['safe']);
            assertTrue(!str_contains($rows[0]['OLD_DATA'], 'mysql-secret'));
            assertTrue(!str_contains($rows[0]['OLD_DATA'], 'mysql-token'));

            foreach ([
                static fn() => EventLogTable::update((int)$rows[0]['ID'], ['OPERATION' => 'changed']),
                static fn() => EventLogTable::delete((int)$rows[0]['ID']),
            ] as $operation) {
                $exception = expectException($operation, \Exception::class);
                assertSame('Read-only table', $exception->getMessage());
            }
            assertSame($rows, eventLogRows($pdo));
        },
        'MySQL every booking operation writes exactly one event including update and restore' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            exerciseEventLogLifecycle($pdo);
            assertSame(0, (int)$pdo->query(
                'SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE <> TOTAL - RESERVED OR AVAILABLE < 0'
            )->fetchColumn());
        },
        'MySQL failed business operations and event INSERT errors roll back without false events' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-20', 1, 0, 1);
            UserModel::$administrators = [100 => true, 10 => false];
            expectException(
                static fn() => eventBookingService()->create([
                    'USER_ID' => 10,
                    'OWNER_ID' => 10,
                    'DATE_FROM' => '2026-12-20',
                    'DATE_TO' => '2026-12-20',
                    'RETURN_DATE' => '2026-12-22',
                    'CARD_QTY' => 2,
                ]),
                \DomainException::class
            );
            assertSame([], eventLogRows($pdo));

            $bookingId = createEventBooking($pdo);
            $bookingBefore = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
            $stockBefore = $pdo->query('SELECT * FROM b_enplus_card_stock')->fetchAll();
            $logsBefore = eventLogRows($pdo);
            $pdo->exec(
                "CREATE TRIGGER fail_event_insert_task136 BEFORE INSERT ON b_enplus_event_log FOR EACH ROW
                 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced event failure'"
            );
            try {
                expectException(static fn() => eventBookingService()->cancel($bookingId, 10), PDOException::class);
            } finally {
                $pdo->exec('DROP TRIGGER IF EXISTS fail_event_insert_task136');
            }
            assertSame($bookingBefore, $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch());
            assertSame($stockBefore, $pdo->query('SELECT * FROM b_enplus_card_stock')->fetchAll());
            assertSame($logsBefore, eventLogRows($pdo));
            assertTrue(!$pdo->inTransaction());

            eventBookingService()->cancel($bookingId, 10);
            $afterCancel = eventLogRows($pdo);
            assertSame(count($logsBefore) + 1, count($afterCancel));
            expectException(static fn() => eventBookingService()->cancel($bookingId, 10), \DomainException::class);
            assertSame($afterCancel, eventLogRows($pdo));
        },
        'MySQL stock_edit is transactional, R2 and contains complete old/new stock JSON' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-20', 10, 2, 8);
            UserModel::$administrators = [100 => true];
            $service = ServiceLocator::getInstance()->get(NsiService::class);
            assertTrue($service instanceof NsiService);

            $result = $service->updateStock('2026-12-20', 12, 100);

            assertSame(10, $result['available']);
            $event = assertEventLogEntry($pdo, 1, 'stock_edit', 100, 'R2', 'stock');
            assertSame($result['id'], (int)$event['ENTITY_ID']);
            $old = json_decode($event['OLD_DATA'], true, 512, JSON_THROW_ON_ERROR);
            $new = json_decode($event['NEW_DATA'], true, 512, JSON_THROW_ON_ERROR);
            assertSame(['TOTAL' => 10, 'RESERVED' => 2, 'AVAILABLE' => 8], [
                'TOTAL' => $old['TOTAL'], 'RESERVED' => $old['RESERVED'], 'AVAILABLE' => $old['AVAILABLE'],
            ]);
            assertSame(['TOTAL' => 12, 'RESERVED' => 2, 'AVAILABLE' => 10], [
                'TOTAL' => $new['TOTAL'], 'RESERVED' => $new['RESERVED'], 'AVAILABLE' => $new['AVAILABLE'],
            ]);

            $stockBefore = $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch();
            $logsBefore = eventLogRows($pdo);
            $pdo->exec(
                "CREATE TRIGGER fail_stock_event_task136 BEFORE INSERT ON b_enplus_event_log FOR EACH ROW
                 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced stock event failure'"
            );
            try {
                expectException(static fn() => $service->updateStock('2026-12-20', 11, 100), PDOException::class);
            } finally {
                $pdo->exec('DROP TRIGGER IF EXISTS fail_stock_event_task136');
            }
            assertSame($stockBefore, $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch());
            assertSame($logsBefore, eventLogRows($pdo));
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK EventLog MySQL: {$name}\n";
    }

    return count($tests);
}
