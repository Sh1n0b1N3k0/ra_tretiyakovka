<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Agent\NotificationAgent;
use Beta\Enplus\Booking\Controller\NsiController;
use Beta\Enplus\Booking\Model\BookingTable;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Diag\Debug;
use Bitrix\Main\Mail\Event;
use PDO;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;

function notificationRecipients(): array
{
    return array_map(
        static fn(array $event): string => $event['C_FIELDS']['EMAIL'],
        Event::$sent
    );
}

function exerciseNotificationCopiesLifecycle(PDO $pdo): void
{
    Option::set('enplus.booking', 'vk_emails', '["vk1@example.test","vk2@example.test"]');
    Option::set('enplus.booking', 'mail_site_id', ' s2 ');
    Option::set('enplus.booking', 'mail_language_id', ' en ');
    addNotificationUser(90, 'owner90@example.test');
    addNotificationBooking(801, 90, 'new', '2026-12-20', '2026-12-20');

    NotificationAgent::run(notificationRunNow('2026-12-20 00:30:00'));

    assertSame(['ENPLUS_T01', 'ENPLUS_T01', 'ENPLUS_T01', 'ENPLUS_T02', 'ENPLUS_T02', 'ENPLUS_T02'], array_column(
        Event::$sent,
        'EVENT_NAME'
    ));
    assertSame([
        'owner90@example.test', 'vk1@example.test', 'vk2@example.test',
        'owner90@example.test', 'vk1@example.test', 'vk2@example.test',
    ], notificationRecipients());
    assertSame('2026-12-20', notificationMarkers($pdo, 801)['NOTIF_T01_DATE']);
    assertSame('2026-12-20', notificationMarkers($pdo, 801)['NOTIF_T02_DATE']);
    foreach (Event::$sent as $event) {
        assertSame('s2', $event['LID']);
        assertSame('en', $event['LANGUAGE_ID']);
    }

    Event::$sent = [];
    NotificationAgent::run(notificationRunNow('2026-12-20 01:00:00'));
    assertSame([], Event::$sent);

    UserModel::$administrators = [100 => true];
    $controller = new NsiController();
    $controller->setCurrentUser(new CurrentUser(100));
    $controller->vkemailUpdateAction([' New-VK@example.test ', 'new-vk@example.test']);
    BookingTable::update(801, [
        'DATE_FROM' => '2026-12-21',
        'DATE_TO' => '2026-12-21',
        'RETURN_DATE' => '2026-12-21',
    ]);
    NotificationAgent::run(notificationRunNow('2026-12-21 00:30:00'));
    assertSame([
        'owner90@example.test', 'new-vk@example.test',
        'owner90@example.test', 'new-vk@example.test',
    ], notificationRecipients());
    assertTrue(!in_array('vk1@example.test', notificationRecipients(), true));
}

function exerciseNotificationCopyFailures(PDO $pdo): void
{
    Option::set('enplus.booking', 'vk_emails', '["copy1@example.test","broken@example.test","copy2@example.test"]');
    addNotificationUser(91, 'owner91@example.test');
    addNotificationBooking(802, 91, 'new', '2026-12-20', '2026-12-21');
    Event::$failFor = ['802:ENPLUS_T01:broken@example.test'];

    NotificationAgent::run(notificationRunNow('2026-12-20 00:30:00'));

    assertSame(['owner91@example.test', 'copy1@example.test', 'copy2@example.test'], notificationRecipients());
    assertSame('2026-12-20', notificationMarkers($pdo, 802)['NOTIF_T01_DATE']);
    assertSame(1, count(Debug::$records));
    assertTrue(str_contains(Debug::$records[0]['message'], 'broken@example.test'));
    assertTrue(str_contains(Debug::$records[0]['message'], 'booking #802'));

    Event::$sent = [];
    NotificationAgent::run(notificationRunNow('2026-12-20 02:00:00'));
    assertSame([], Event::$sent);

    addNotificationBooking(803, 91, 'new', '2026-12-20', '2026-12-21');
    Event::$failFor = ['803:ENPLUS_T01'];
    NotificationAgent::run(notificationRunNow('2026-12-20 03:00:00'));
    assertSame([], Event::$sent);
    assertSame(null, notificationMarkers($pdo, 803)['NOTIF_T01_DATE']);
    assertTrue(!in_array('copy1@example.test', notificationRecipients(), true));
}

function exerciseNotificationT03Copies(PDO $pdo): void
{
    Option::set('enplus.booking', 'vk_emails', '["t03-copy1@example.test","t03-copy2@example.test"]');
    addNotificationUser(92, 'owner92@example.test');
    addNotificationBooking(804, 92, 'issued', '2026-12-10', '2026-12-11');
    BookingTable::update(804, [
        'IS_OVERDUE' => 'Y',
        'NOTIF_T03_SCHEDULED_DATE' => '2026-12-20',
    ]);
    Event::$failFor = ['804:ENPLUS_T03:t03-copy1@example.test'];

    NotificationAgent::run(notificationRunNow('2026-12-20 00:30:00'));

    assertSame(['ENPLUS_T03', 'ENPLUS_T03'], array_column(Event::$sent, 'EVENT_NAME'));
    assertSame(['owner92@example.test', 't03-copy2@example.test'], notificationRecipients());
    assertSame('2026-12-20', notificationMarkers($pdo, 804)['NOTIF_T03_DATE']);
    assertSame('2026-12-20', notificationMarkers($pdo, 804)['NOTIF_T03_SCHEDULED_DATE']);
    assertSame(1, count(Debug::$records));
    assertTrue(str_contains(Debug::$records[0]['message'], 't03-copy1@example.test'));

    Event::$sent = [];
    Event::$failFor = [];
    NotificationAgent::run(notificationRunNow('2026-12-20 01:00:00'));
    assertSame([], Event::$sent);
}

function exerciseNotificationInvalidCopyConfiguration(PDO $pdo): void
{
    Option::set('enplus.booking', 'vk_emails', 'not-json');
    addNotificationUser(93, 'owner93@example.test');
    addNotificationBooking(805, 93, 'new', '2026-12-20', '2026-12-21');

    NotificationAgent::run(notificationRunNow('2026-12-20 00:30:00'));

    assertSame(['owner93@example.test'], notificationRecipients());
    assertSame('2026-12-20', notificationMarkers($pdo, 805)['NOTIF_T01_DATE']);
    assertSame(1, count(Debug::$records));
    assertTrue(str_contains(Debug::$records[0]['message'], 'INVALID_VK_EMAILS'));
}

function runNotificationCopiesUnitTests(): int
{
    $tests = [
        'T01/T02 primary and all copies share ENPLUS events, dedup and updated Option list on next trigger' => static function (): void {
            $pdo = createSqliteConnection();
            exerciseNotificationCopiesLifecycle($pdo);
        },
        'partial copy failures preserve primary marker and continue; primary failure starts no copies' => static function (): void {
            $pdo = createSqliteConnection();
            exerciseNotificationCopyFailures($pdo);
        },
        'scheduled T03 copies continue after one failure without duplicate primary or copy on rerun' => static function (): void {
            $pdo = createSqliteConnection();
            exerciseNotificationT03Copies($pdo);
        },
        'invalid copy configuration logs an error but preserves primary delivery and marker' => static function (): void {
            $pdo = createSqliteConnection();
            exerciseNotificationInvalidCopyConfiguration($pdo);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Notification copies unit: {$name}\n";
    }

    return count($tests);
}
