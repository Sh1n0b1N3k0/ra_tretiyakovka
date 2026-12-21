<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Agent\NotificationAgent;
use Beta\Enplus\Booking\Model\BookingTable;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Diag\Debug;
use Bitrix\Main\Mail\Event;
use Bitrix\Main\UserTable;
use DateTimeImmutable;
use DateTimeZone;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;

function notificationToday(): string
{
    date_default_timezone_set('Europe/Moscow');

    return (new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
}

function notificationTemplateDate(string $date): string
{
    $value = new DateTimeImmutable($date, new DateTimeZone('Europe/Moscow'));
    $months = [
        1 => 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня',
        'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря',
    ];
    $days = [
        1 => 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота', 'воскресенье',
    ];

    return sprintf(
        '%d %s %s (%s)',
        (int)$value->format('j'),
        $months[(int)$value->format('n')],
        $value->format('Y'),
        $days[(int)$value->format('N')]
    );
}

function addNotificationUser(int $id, string $email): void
{
    UserTable::add([
        'ID' => $id,
        'EMAIL' => $email,
        'NAME' => 'User',
        'LAST_NAME' => (string)$id,
    ]);
}

function addNotificationBooking(
    int $id,
    int $ownerId,
    string $status,
    string $dateFrom,
    string $returnDate
): void {
    BookingTable::add([
        'ID' => $id,
        'USER_ID' => $ownerId,
        'OWNER_ID' => $ownerId,
        'DATE_FROM' => $dateFrom,
        'DATE_TO' => $dateFrom,
        'RETURN_DATE' => $returnDate,
        'CARD_QTY' => 2,
        'STATUS' => $status,
        'RESERVED_DATES' => '[]',
    ]);
}

function runNotificationAgentUnitTests(): int
{
    $tests = [
        'D7 selection sends T-01/T-02 only to due new/issued bookings' => static function (): void {
            createSqliteConnection();
            $today = notificationToday();
            $tomorrow = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');

            foreach ([1, 2, 3, 4] as $id) {
                addNotificationUser($id, "owner{$id}@example.test");
            }
            addNotificationBooking(101, 1, 'new', $today, $tomorrow);
            addNotificationBooking(102, 2, 'issued', $tomorrow, $today);
            addNotificationBooking(103, 3, 'closed', $today, $today);
            addNotificationBooking(104, 4, 'new', $tomorrow, $tomorrow);

            $return = NotificationAgent::run();

            assertSame('\\Beta\\Enplus\\Booking\\Agent\\NotificationAgent::run();', $return);
            assertSame('Europe/Moscow', date_default_timezone_get());
            assertSame(2, count(Event::$sent));
            assertSame('ENPLUS_T01', Event::$sent[0]['EVENT_NAME']);
            assertSame('ENPLUS_T02', Event::$sent[1]['EVENT_NAME']);
            assertSame(101, Event::$sent[0]['C_FIELDS']['BOOKING_ID']);
            assertSame(102, Event::$sent[1]['C_FIELDS']['BOOKING_ID']);
            assertSame('owner1@example.test', Event::$sent[0]['C_FIELDS']['EMAIL']);
            assertSame('owner2@example.test', Event::$sent[1]['C_FIELDS']['EMAIL']);
            assertSame(notificationTemplateDate($today), Event::$sent[0]['C_FIELDS']['DATE_FROM']);
            assertSame(notificationTemplateDate($today), Event::$sent[1]['C_FIELDS']['RETURN_DATE']);
            assertSame(2, Event::$sent[0]['C_FIELDS']['CARD_QTY']);
            assertSame([], Debug::$records);
        },
        'Per-booking catch logs one transport failure and continues the iteration' => static function (): void {
            createSqliteConnection();
            $today = notificationToday();
            $tomorrow = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');

            foreach ([1, 2, 3] as $id) {
                addNotificationUser($id, "owner{$id}@example.test");
            }
            addNotificationBooking(201, 1, 'new', $today, $tomorrow);
            addNotificationBooking(202, 2, 'issued', $tomorrow, $today);
            addNotificationBooking(203, 3, 'new', $today, $tomorrow);
            Event::$failFor = ['201:ENPLUS_T01'];

            NotificationAgent::run();

            assertSame(2, count(Event::$sent));
            assertSame([202, 203], array_map(
                static fn(array $event): int => $event['C_FIELDS']['BOOKING_ID'],
                Event::$sent
            ));
            assertSame(1, count(Debug::$records));
            assertTrue(str_contains(Debug::$records[0]['message'], 'booking #201'));
            assertSame('enplus_booking_errors', Debug::$records[0]['channel']);
        },
        'notification primary event uses configured mail site and language without changing recipient or marker' => static function (): void {
            $pdo = createSqliteConnection();
            $today = notificationToday();
            $tomorrow = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
            Option::set('enplus.booking', 'mail_site_id', ' s2 ');
            Option::set('enplus.booking', 'mail_language_id', ' en ');
            addNotificationUser(1, 'owner1@example.test');
            addNotificationBooking(151, 1, 'new', $today, $tomorrow);

            NotificationAgent::run();

            assertSame(1, count(Event::$sent));
            assertSame('s2', Event::$sent[0]['LID']);
            assertSame('en', Event::$sent[0]['LANGUAGE_ID']);
            assertSame('owner1@example.test', Event::$sent[0]['C_FIELDS']['EMAIL']);
            assertSame($today, $pdo->query('SELECT NOTIF_T01_DATE FROM b_enplus_booking WHERE ID = 151')->fetchColumn());
        },
        'Registration and module installer configure the daily 00:30 MSK agent' => static function (): void {
            createSqliteConnection();
            NotificationAgent::register();
            $name = '\\Beta\\Enplus\\Booking\\Agent\\NotificationAgent::run();';

            assertSame('Y', \CAgent::$agents[$name]['periodic']);
            assertSame(86400, \CAgent::$agents[$name]['interval']);
            assertSame('Y', \CAgent::$agents[$name]['active']);
            \Enplus\Tests\assertTrue(preg_match('/^\d{2}\.\d{2}\.\d{4} 00:30:00$/', (string)\CAgent::$agents[$name]['next_exec']) === 1);
            assertSame('enplus.booking', \CAgent::$agents[$name]['module']);

            \CAgent::reset();
            require_once dirname(__DIR__, 2) . '/local/modules/enplus.booking/install/index.php';
            $module = new \enplus_booking();
            $module->InstallAgents();

            assertSame(2, count(\CAgent::$agents));
            assertSame(86400, \CAgent::$agents[$name]['interval']);
            \Enplus\Tests\assertTrue(preg_match('/^\d{2}\.\d{2}\.\d{4} 00:30:00$/', (string)\CAgent::$agents[$name]['next_exec']) === 1);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Notification unit: {$name}\n";
    }

    return count($tests);
}
