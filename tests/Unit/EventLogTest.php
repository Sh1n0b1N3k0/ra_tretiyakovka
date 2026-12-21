<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\AdminAccessController;
use Beta\Enplus\Booking\Dto\BookingDto;
use Beta\Enplus\Booking\Model\EventLogTable;
use Beta\Enplus\Booking\Service\BookingService;
use Beta\Enplus\Booking\Service\EventLogService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\DI\ServiceLocator;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\insertStock;

function eventLogService(): EventLogService
{
    $service = ServiceLocator::getInstance()->get(EventLogService::class);
    assertTrue($service instanceof EventLogService);

    return $service;
}

function eventBookingService(): BookingService
{
    $service = ServiceLocator::getInstance()->get(BookingService::class);
    assertTrue($service instanceof BookingService);

    return $service;
}

function eventLogRows(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM b_enplus_event_log ORDER BY ID')->fetchAll();
}

function assertEventLogEntry(
    PDO $pdo,
    int $expectedCount,
    string $operation,
    int $actorId,
    string $actorRole,
    string $entityType = 'booking'
): array {
    $rows = eventLogRows($pdo);
    assertSame($expectedCount, count($rows));
    $event = $rows[$expectedCount - 1];
    assertSame($operation, $event['OPERATION']);
    assertSame($actorId, (int)$event['ACTOR_ID']);
    assertSame($actorRole, $event['ACTOR_ROLE']);
    assertSame($entityType, $event['ENTITY_TYPE']);

    return $event;
}

function createEventBooking(PDO $pdo, string $date = '2026-12-20'): int
{
    return eventBookingService()->create([
        'USER_ID' => 10,
        'OWNER_ID' => 10,
        'DATE_FROM' => $date,
        'DATE_TO' => $date,
        'RETURN_DATE' => '2026-12-22',
        'CARD_QTY' => 1,
    ]);
}

function exerciseEventLogLifecycle(PDO $pdo): void
{
    insertStock($pdo, '2026-12-20', 50, 0, 50);
    insertStock($pdo, '2026-12-21', 50, 0, 50);
    ServiceLocator::getInstance()->set(
        \Beta\Enplus\Booking\Service\ValidationService::class,
        validationService('2026-12-19 12:00:00')
    );
    UserModel::$administrators = [100 => true, 10 => false, 200 => false];
    UserModel::$accessCodes = [];
    $count = 0;

    $first = createEventBooking($pdo);
    $event = assertEventLogEntry($pdo, ++$count, 'create', 10, 'R1');
    assertSame(null, $event['OLD_DATA']);
    assertSame('new', json_decode($event['NEW_DATA'], true, 512, JSON_THROW_ON_ERROR)['STATUS']);

    eventBookingService()->update($first, new BookingDto('2026-12-21', '2026-12-21', 1, 10, 10));
    $event = assertEventLogEntry($pdo, ++$count, 'update', 10, 'R1');
    assertSame('2026-12-20', json_decode($event['OLD_DATA'], true, 512, JSON_THROW_ON_ERROR)['DATE_FROM']);
    assertSame('2026-12-21', json_decode($event['NEW_DATA'], true, 512, JSON_THROW_ON_ERROR)['DATE_FROM']);

    eventBookingService()->issue($first, 100);
    $event = assertEventLogEntry($pdo, ++$count, 'issue', 100, 'R2');
    assertSame('new', json_decode($event['OLD_DATA'], true, 512, JSON_THROW_ON_ERROR)['STATUS']);
    assertSame('issued', json_decode($event['NEW_DATA'], true, 512, JSON_THROW_ON_ERROR)['STATUS']);

    eventBookingService()->unissue($first, 100);
    assertEventLogEntry($pdo, ++$count, 'unissue', 100, 'R2');
    eventBookingService()->issue($first, 100);
    assertEventLogEntry($pdo, ++$count, 'issue', 100, 'R2');
    eventBookingService()->close($first, 100);
    assertEventLogEntry($pdo, ++$count, 'close', 100, 'R2');
    eventBookingService()->unclose($first, 100);
    assertEventLogEntry($pdo, ++$count, 'unclose', 100, 'R2');
    eventBookingService()->close($first, 100);
    assertEventLogEntry($pdo, ++$count, 'close', 100, 'R2');

    $second = createEventBooking($pdo);
    assertEventLogEntry($pdo, ++$count, 'create', 10, 'R1');
    eventBookingService()->cancel($second, 10);
    assertEventLogEntry($pdo, ++$count, 'cancel', 10, 'R1');

    $third = createEventBooking($pdo);
    assertEventLogEntry($pdo, ++$count, 'create', 10, 'R1');
    eventBookingService()->archive($third);
    $event = assertEventLogEntry($pdo, ++$count, 'archive', 0, 'system');
    assertSame('archived', json_decode($event['NEW_DATA'], true, 512, JSON_THROW_ON_ERROR)['STATUS']);
    eventBookingService()->restore($third, 100);
    assertEventLogEntry($pdo, ++$count, 'restore', 100, 'R2');

    assertSame(13, $count);
    assertSame([
        'create' => 3,
        'update' => 1,
        'issue' => 2,
        'unissue' => 1,
        'close' => 2,
        'unclose' => 1,
        'cancel' => 1,
        'archive' => 1,
        'restore' => 1,
    ], array_count_values(array_column(eventLogRows($pdo), 'OPERATION')));
    assertSame(13, (int)$pdo->query(
        "SELECT COUNT(*) FROM b_enplus_event_log WHERE ENTITY_TYPE = 'booking'"
    )->fetchColumn());
}

function runEventLogUnitTests(): int
{
    $tests = [
        'EventLogService writes MSK timestamp, R1/R2/system actors and redacted JSON through DI' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [100 => true, 200 => false];
            UserModel::$accessCodes = [];
            date_default_timezone_set('UTC');
            $before = time();

            eventLogService()->log('create', 'booking', 1, 200, [
                'password' => 'plain-secret',
                'nested' => ['api_token' => 'token-secret', 'safe' => 'Значение'],
            ], ['STATUS' => 'new']);
            eventLogService()->log('update', 'booking', 1, 100, ['STATUS' => 'new'], ['STATUS' => 'issued']);
            eventLogService()->log('archive', 'booking', 1, 0, ['STATUS' => 'new'], ['STATUS' => 'archived']);

            $rows = eventLogRows($pdo);
            assertSame(3, count($rows));
            assertSame(['R1', 'R2', 'system'], array_column($rows, 'ACTOR_ROLE'));
            assertSame(0, (int)$rows[2]['ACTOR_ID']);
            assertSame('Europe/Moscow', date_default_timezone_get());
            $timestamp = new DateTimeImmutable($rows[0]['TIMESTAMP'], new DateTimeZone('Europe/Moscow'));
            assertTrue($timestamp->getTimestamp() >= $before - 2 && $timestamp->getTimestamp() <= time() + 2);
            $old = json_decode($rows[0]['OLD_DATA'], true, 512, JSON_THROW_ON_ERROR);
            assertSame('[redacted]', $old['password']);
            assertSame('[redacted]', $old['nested']['api_token']);
            assertSame('Значение', $old['nested']['safe']);
            assertTrue(!str_contains($rows[0]['OLD_DATA'], 'plain-secret'));
            assertTrue(!str_contains($rows[0]['OLD_DATA'], 'token-secret'));
        },
        'EventLogTable update and delete are read-only and invalid entity writes nothing' => static function (): void {
            $pdo = createSqliteConnection();
            eventLogService()->log('create', 'booking', 1, 0, null, ['STATUS' => 'new']);
            $before = eventLogRows($pdo);

            foreach ([
                static fn() => EventLogTable::update(1, ['OPERATION' => 'changed']),
                static fn() => EventLogTable::delete(1),
            ] as $operation) {
                $exception = expectException($operation, \Exception::class);
                assertSame('Read-only table', $exception->getMessage());
            }
            expectException(
                static fn() => eventLogService()->log('create', 'closed_date', 1, 0, null, []),
                \InvalidArgumentException::class
            );
            assertSame($before, eventLogRows($pdo));
        },
        'every successful booking operation writes exactly one transactional event with old and new state' => static function (): void {
            $pdo = createSqliteConnection();
            exerciseEventLogLifecycle($pdo);
        },
        'wrong statuses and repeated transitions preserve the event log exactly' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-20', 10, 0, 10);
            UserModel::$administrators = [100 => true, 10 => false];
            $bookingId = createEventBooking($pdo);
            eventBookingService()->archive($bookingId);
            eventBookingService()->restore($bookingId, 100);
            $before = eventLogRows($pdo);

            expectException(static fn() => eventBookingService()->restore($bookingId, 100), \DomainException::class);
            assertSame($before, eventLogRows($pdo));
            $cancelled = createEventBooking($pdo);
            eventBookingService()->cancel($cancelled, 10);
            $afterCancel = eventLogRows($pdo);
            assertSame(count($before) + 2, count($afterCancel));
            expectException(static fn() => eventBookingService()->cancel($cancelled, 10), \DomainException::class);
            expectException(static fn() => eventBookingService()->issue($cancelled, 100), \DomainException::class);
            assertSame($afterCancel, eventLogRows($pdo));
        },
        'business failures and event INSERT failure leave no false log or partial business change' => static function (): void {
            $pdo = createSqliteConnection();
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
                "CREATE TRIGGER fail_event_insert BEFORE INSERT ON b_enplus_event_log
                 BEGIN SELECT RAISE(ABORT, 'forced event failure'); END"
            );

            expectException(static fn() => eventBookingService()->cancel($bookingId, 10), PDOException::class);

            assertSame($bookingBefore, $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch());
            assertSame($stockBefore, $pdo->query('SELECT * FROM b_enplus_card_stock')->fetchAll());
            assertSame($logsBefore, eventLogRows($pdo));
            assertTrue(!$pdo->inTransaction());
        },
        'service registration, uninstall DDL and future eventlog_view permission are ready for R2 only' => static function (): void {
            createSqliteConnection();
            $root = dirname(__DIR__, 2);
            $settings = require $root . '/local/modules/enplus.booking/.settings.php';
            assertSame(
                EventLogService::class,
                $settings['services']['value'][EventLogService::class]['className']
            );
            $uninstall = file_get_contents($root . '/local/modules/enplus.booking/install/db/mysql/uninstall.sql');
            assertTrue(is_string($uninstall) && str_contains($uninstall, 'DROP TABLE IF EXISTS b_enplus_event_log;'));

            UserModel::$administrators = [100 => true, 200 => false];
            assertTrue(AdminAccessController::can(100, ActionDictionary::ACTION_EVENTLOG_VIEW));
            assertTrue(!AdminAccessController::can(200, ActionDictionary::ACTION_EVENTLOG_VIEW));
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK EventLog unit: {$name}\n";
    }

    return count($tests);
}
