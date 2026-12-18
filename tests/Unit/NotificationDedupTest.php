<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Agent\NotificationAgent;
use Beta\Enplus\Booking\Model\BookingTable;
use Bitrix\Main\Diag\Debug;
use Bitrix\Main\Mail\Event;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;

function notificationRunNow(string $time, string $timezone = 'Europe/Moscow'): DateTimeImmutable
{
    return new DateTimeImmutable($time, new DateTimeZone($timezone));
}

function notificationMarkers(PDO $pdo, int $bookingId): array
{
    return $pdo->query(
        'SELECT NOTIF_T01_DATE, NOTIF_T02_DATE, NOTIF_T03_DATE, NOTIF_T03_SCHEDULED_DATE
         FROM b_enplus_booking WHERE ID = ' . $bookingId
    )->fetch();
}

function exerciseNotificationDedupLifecycle(PDO $pdo): void
{
    addNotificationUser(77, 'dedup@example.test');
    addNotificationBooking(701, 77, 'new', '2026-12-20', '2026-12-20');

    NotificationAgent::run(notificationRunNow('2026-12-20 00:30:00'));
    assertSame(['ENPLUS_T01', 'ENPLUS_T02'], array_column(Event::$sent, 'EVENT_NAME'));
    assertSame([
        'NOTIF_T01_DATE' => '2026-12-20',
        'NOTIF_T02_DATE' => '2026-12-20',
        'NOTIF_T03_DATE' => null,
        'NOTIF_T03_SCHEDULED_DATE' => null,
    ], notificationMarkers($pdo, 701));
    $afterFirst = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = 701')->fetch();

    Event::$sent = [];
    NotificationAgent::run(notificationRunNow('2026-12-20 23:59:59'));
    assertSame([], Event::$sent);
    assertSame($afterFirst, $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = 701')->fetch());

    NotificationAgent::run(notificationRunNow('2026-12-21 00:30:00'));
    assertSame([], Event::$sent);
    assertSame('2026-12-20', notificationMarkers($pdo, 701)['NOTIF_T01_DATE']);

    BookingTable::update(701, [
        'DATE_FROM' => '2026-12-21',
        'DATE_TO' => '2026-12-21',
        'RETURN_DATE' => '2026-12-21',
    ]);
    NotificationAgent::run(notificationRunNow('2026-12-20 23:30:00', 'UTC'));
    assertSame(['ENPLUS_T01', 'ENPLUS_T02'], array_column(Event::$sent, 'EVENT_NAME'));
    assertSame('2026-12-21', notificationMarkers($pdo, 701)['NOTIF_T01_DATE']);
    assertSame('2026-12-21', notificationMarkers($pdo, 701)['NOTIF_T02_DATE']);
    assertSame('Europe/Moscow', date_default_timezone_get());

    Event::$sent = [];
    NotificationAgent::run(notificationRunNow('2026-12-22 00:30:00'));
    assertSame([], Event::$sent);
}

function exerciseNotificationTransportRetry(PDO $pdo): void
{
    addNotificationUser(78, 'transport@example.test');
    addNotificationBooking(702, 78, 'new', '2026-12-20', '2026-12-21');
    Event::$failFor = ['702:ENPLUS_T01'];

    NotificationAgent::run(notificationRunNow('2026-12-20 00:30:00'));

    assertSame([], Event::$sent);
    assertSame(null, notificationMarkers($pdo, 702)['NOTIF_T01_DATE']);
    assertSame(1, count(Debug::$records));
    assertTrue(str_contains(Debug::$records[0]['message'], 'booking #702'));
    assertTrue(str_contains(Debug::$records[0]['message'], 'ENPLUS_T01'));
    assertSame('enplus_booking_errors', Debug::$records[0]['channel']);

    Event::$failFor = [];
    NotificationAgent::run(notificationRunNow('2026-12-20 01:00:00'));
    assertSame(['ENPLUS_T01'], array_column(Event::$sent, 'EVENT_NAME'));
    assertSame('2026-12-20', notificationMarkers($pdo, 702)['NOTIF_T01_DATE']);

    Event::$sent = [];
    NotificationAgent::run(notificationRunNow('2026-12-20 02:00:00'));
    assertSame([], Event::$sent);
}

function exerciseNotificationT03Semantics(PDO $pdo): void
{
    addNotificationUser(79, 't03@example.test');
    addNotificationBooking(703, 79, 'issued', '2026-12-10', '2026-12-11');
    BookingTable::update(703, [
        'IS_OVERDUE' => 'Y',
        'NOTIF_T03_SCHEDULED_DATE' => '2026-12-20',
    ]);

    NotificationAgent::run(notificationRunNow('2026-12-19 00:30:00'));
    assertSame([], Event::$sent);
    assertSame(null, notificationMarkers($pdo, 703)['NOTIF_T03_DATE']);

    NotificationAgent::run(notificationRunNow('2026-12-20 00:30:00'));
    assertSame(['ENPLUS_T03'], array_column(Event::$sent, 'EVENT_NAME'));
    assertSame(notificationTemplateDate('2026-12-20'), Event::$sent[0]['C_FIELDS']['OVERDUE_DATE']);
    assertSame([
        'NOTIF_T01_DATE' => null,
        'NOTIF_T02_DATE' => null,
        'NOTIF_T03_DATE' => '2026-12-20',
        'NOTIF_T03_SCHEDULED_DATE' => '2026-12-20',
    ], notificationMarkers($pdo, 703));

    Event::$sent = [];
    NotificationAgent::run(notificationRunNow('2026-12-20 12:00:00'));
    assertSame([], Event::$sent);
    NotificationAgent::run(notificationRunNow('2026-12-21 00:30:00'));
    assertSame([], Event::$sent);

    BookingTable::update(703, ['NOTIF_T03_SCHEDULED_DATE' => '2026-12-22']);
    NotificationAgent::run(notificationRunNow('2026-12-21 23:00:00'));
    assertSame([], Event::$sent);
    NotificationAgent::run(notificationRunNow('2026-12-22 00:30:00'));
    assertSame(['ENPLUS_T03'], array_column(Event::$sent, 'EVENT_NAME'));
    assertSame('2026-12-22', notificationMarkers($pdo, 703)['NOTIF_T03_DATE']);
    assertSame('2026-12-22', notificationMarkers($pdo, 703)['NOTIF_T03_SCHEDULED_DATE']);

    Event::$sent = [];
    Event::$failFor = ['703:ENPLUS_T03'];
    BookingTable::update(703, ['NOTIF_T03_SCHEDULED_DATE' => '2026-12-23']);
    NotificationAgent::run(notificationRunNow('2026-12-23 00:30:00'));
    assertSame([], Event::$sent);
    assertSame('2026-12-22', notificationMarkers($pdo, 703)['NOTIF_T03_DATE']);
    assertSame('2026-12-23', notificationMarkers($pdo, 703)['NOTIF_T03_SCHEDULED_DATE']);
    Event::$failFor = [];
    NotificationAgent::run(notificationRunNow('2026-12-23 01:00:00'));
    assertSame(['ENPLUS_T03'], array_column(Event::$sent, 'EVENT_NAME'));
    assertSame('2026-12-23', notificationMarkers($pdo, 703)['NOTIF_T03_DATE']);
}

function runNotificationDedupUnitTests(): int
{
    $tests = [
        'second run is silent, next day has no false trigger and new valid T01/T02 triggers send once in MSK' => static function (): void {
            $pdo = createSqliteConnection();
            exerciseNotificationDedupLifecycle($pdo);
        },
        'transport failure leaves no marker and same-day retry succeeds without a later duplicate' => static function (): void {
            $pdo = createSqliteConnection();
            exerciseNotificationTransportRetry($pdo);
        },
        'T03 scheduled and sent dates preserve first send, dedup, next-day silence and new valid schedules' => static function (): void {
            $pdo = createSqliteConnection();
            exerciseNotificationT03Semantics($pdo);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Notification dedup unit: {$name}\n";
    }

    return count($tests);
}
