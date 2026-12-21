<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Agent\NotificationAgent;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Diag\Debug;
use Bitrix\Main\Mail\Event;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\Unit\addNotificationBooking;
use function Enplus\Tests\Unit\addNotificationUser;
use function Enplus\Tests\Unit\notificationToday;
use function Enplus\Tests\Unit\notificationTemplateDate;

function resetNotificationMysqlSchema(\PDO $pdo): void
{
    resetMysqlSchema($pdo);
    $pdo->exec('DROP TABLE IF EXISTS b_enplus_test_user');
    $pdo->exec('CREATE TABLE b_enplus_test_user (
        ID INT UNSIGNED NOT NULL PRIMARY KEY,
        EMAIL VARCHAR(255) NULL,
        NAME VARCHAR(100) NULL,
        SECOND_NAME VARCHAR(100) NULL,
        LAST_NAME VARCHAR(100) NULL,
        LOGIN VARCHAR(255) NULL,
        ACTIVE CHAR(1) NOT NULL DEFAULT \'Y\',
        WORK_COMPANY VARCHAR(255) NULL,
        WORK_POSITION VARCHAR(255) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

function runNotificationAgentIntegrationTests(): int
{
    $tests = [
        'MySQL D7 IN selection and T-01/T-02 delivery use only active bookings' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            $today = notificationToday();
            $tomorrow = (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');

            foreach ([11, 12, 13] as $id) {
                addNotificationUser($id, "mysql{$id}@example.test");
            }
            addNotificationBooking(301, 11, 'new', $today, $tomorrow);
            addNotificationBooking(302, 12, 'issued', $tomorrow, $today);
            addNotificationBooking(303, 13, 'cancelled', $today, $today);
            Option::set('enplus.booking', 'issue_location', 'MySQL тестовое место выдачи');
            Option::set('enplus.booking', 'return_location', 'MySQL тестовое место возврата');
            Option::set('enplus.booking', 'contact_name', 'MySQL ответственный');
            Option::set('enplus.booking', 'contact_email', 'mysql-responsible@example.test');
            Option::set('enplus.booking', 'backup_email', 'mysql-backup@example.test');
            Option::set('enplus.booking', 'mail_site_id', ' s2 ');
            Option::set('enplus.booking', 'mail_language_id', ' en ');

            NotificationAgent::run();

            assertSame(2, count(Event::$sent));
            assertSame(['ENPLUS_T01', 'ENPLUS_T02'], array_column(Event::$sent, 'EVENT_NAME'));
            assertSame('mysql11@example.test', Event::$sent[0]['C_FIELDS']['EMAIL']);
            assertSame('mysql12@example.test', Event::$sent[1]['C_FIELDS']['EMAIL']);
            assertSame(notificationTemplateDate($today), Event::$sent[0]['C_FIELDS']['DATE_FROM']);
            assertSame(notificationTemplateDate($today), Event::$sent[1]['C_FIELDS']['RETURN_DATE']);
            assertSame('MySQL тестовое место выдачи', Event::$sent[0]['C_FIELDS']['ISSUE_LOCATION']);
            assertSame('MySQL тестовое место возврата', Event::$sent[1]['C_FIELDS']['RETURN_LOCATION']);
            assertSame('mysql-responsible@example.test', Event::$sent[0]['C_FIELDS']['CONTACT_EMAIL']);
            assertSame('mysql-backup@example.test', Event::$sent[0]['C_FIELDS']['ADMIN_EMAIL']);
            assertSame('s2', Event::$sent[0]['LID']);
            assertSame('en', Event::$sent[0]['LANGUAGE_ID']);
            assertSame('s2', Event::$sent[1]['LID']);
            assertSame('en', Event::$sent[1]['LANGUAGE_ID']);
        },
        'MySQL transport exception is logged and does not block later bookings' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            $today = notificationToday();
            $tomorrow = (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');

            addNotificationUser(21, 'mysql21@example.test');
            addNotificationUser(22, 'mysql22@example.test');
            addNotificationBooking(401, 21, 'new', $today, $tomorrow);
            addNotificationBooking(402, 22, 'issued', $tomorrow, $today);
            Event::$failFor = ['401:ENPLUS_T01'];

            NotificationAgent::run();

            assertSame(1, count(Event::$sent));
            assertSame(402, Event::$sent[0]['C_FIELDS']['BOOKING_ID']);
            assertSame(1, count(Debug::$records));
            assertSame('enplus_booking_errors', Debug::$records[0]['channel']);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Notification MySQL: {$name}\n";
    }

    return count($tests);
}
