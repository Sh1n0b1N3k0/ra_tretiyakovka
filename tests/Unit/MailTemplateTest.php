<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Agent\NotificationAgent;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Mail\Event;
use Bitrix\Main\UserTable;
use DateTimeImmutable;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;

function mailTemplateByName(string $eventName): array
{
    foreach (\CEventMessage::$templates as $template) {
        if ($template['EVENT_NAME'] === $eventName) {
            return $template;
        }
    }

    throw new \RuntimeException('Template not found: ' . $eventName);
}

function renderHtmlMailTemplate(string $message, array $fields): string
{
    $rendered = preg_replace_callback(
        '/#HTML_([A-Z0-9_]+)#/',
        static fn(array $match): string => htmlspecialchars(
            (string)($fields[$match[1]] ?? ''),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        ),
        $message
    );
    assertTrue(is_string($rendered));

    return $rendered;
}

function installMailTemplateDoubles(): void
{
    require_once dirname(__DIR__, 2) . '/local/modules/enplus.booking/install/index.php';
    $module = new \enplus_booking();
    $module->InstallMailEvents();
}

function runMailTemplateUnitTests(): int
{
    $tests = [
        'installer double registers ENPLUS types and s1 HTML templates idempotently including ENPLUS_TEST' => static function (): void {
            createSqliteConnection();
            require dirname(__DIR__, 2) . '/local/modules/enplus.booking/default_option.php';
            assertSame('s1', $enplus_booking_default_option['mail_site_id']);
            assertSame('ru', $enplus_booking_default_option['mail_language_id']);
            installMailTemplateDoubles();
            installMailTemplateDoubles();

            assertSame(['ENPLUS_T01', 'ENPLUS_T02', 'ENPLUS_T03', 'ENPLUS_TEST'], array_column(
                \CEventType::$types,
                'EVENT_NAME'
            ));
            assertSame(['ENPLUS_T01', 'ENPLUS_T02', 'ENPLUS_T03', 'ENPLUS_TEST'], array_column(
                \CEventMessage::$templates,
                'EVENT_NAME'
            ));
            assertSame(4, count(\CEventType::$types));
            assertSame(4, count(\CEventMessage::$templates));
            foreach (\CEventType::$types as $type) {
                assertSame('ru', $type['LID']);
            }
            foreach (\CEventMessage::$templates as $template) {
                assertSame(['s1'], $template['LID']);
                assertSame('Y', $template['ACTIVE']);
                assertSame('html', $template['BODY_TYPE']);
                assertSame('#DEFAULT_EMAIL_FROM#', $template['EMAIL_FROM']);
            }

            $t01 = mailTemplateByName('ENPLUS_T01');
            foreach (['#HTML_DATE_FROM#', '#HTML_ISSUE_LOCATION#', '#HTML_CARD_QTY#', '#HTML_USER_NAME#', '#HTML_CONTACT_EMAIL#'] as $placeholder) {
                assertTrue(str_contains($t01['MESSAGE'], $placeholder), $placeholder);
            }
            assertTrue(str_contains($t01['MESSAGE'], 'карты выдаются сегодня'));
            $t02 = mailTemplateByName('ENPLUS_T02');
            foreach (['#HTML_RETURN_DATE#', '#HTML_RETURN_LOCATION#', '#HTML_CONTACT_EMAIL#'] as $placeholder) {
                assertTrue(str_contains($t02['MESSAGE'], $placeholder), $placeholder);
            }
            assertTrue(str_contains($t02['MESSAGE'], 'срок возврата сегодня'));
            $t03 = mailTemplateByName('ENPLUS_T03');
            foreach (['#HTML_RETURN_DATE#', '#HTML_OVERDUE_DATE#', '#HTML_CONTACT_EMAIL#', '#HTML_ADMIN_EMAIL#'] as $placeholder) {
                assertTrue(str_contains($t03['MESSAGE'], $placeholder), $placeholder);
            }
            assertTrue(str_contains($t03['MESSAGE'], 'Просрочен возврат'));
            assertSame('#EMAIL_TO#', mailTemplateByName('ENPLUS_TEST')['EMAIL_TO']);
            assertTrue(!str_contains(json_encode(\CEventMessage::$templates, JSON_THROW_ON_ERROR), 'TRETYAKOVKA_'));
        },
        'site and language options are normalized and template identity is scoped by event and LID' => static function (): void {
            createSqliteConnection();
            Option::set('enplus.booking', 'mail_site_id', ' bad, ');
            Option::set('enplus.booking', 'mail_language_id', '');
            installMailTemplateDoubles();
            assertSame(4, count(\CEventMessage::$templates));
            foreach (\CEventMessage::$templates as $template) {
                assertSame(['s1'], $template['LID']);
            }
            foreach (\CEventType::$types as $type) {
                assertSame('ru', $type['LID']);
            }
            $firstIds = array_column(\CEventMessage::$templates, 'ID');

            Option::set('enplus.booking', 'mail_site_id', ' s2 ');
            Option::set('enplus.booking', 'mail_language_id', ' en ');
            installMailTemplateDoubles();
            installMailTemplateDoubles();

            assertSame(8, count(\CEventMessage::$templates));
            assertSame(8, count(\CEventType::$types));
            assertSame($firstIds, array_slice(array_column(\CEventMessage::$templates, 'ID'), 0, 4));
            foreach (array_slice(\CEventMessage::$templates, 4) as $template) {
                assertSame(['s2'], $template['LID']);
            }
            foreach (array_slice(\CEventType::$types, 4) as $type) {
                assertSame('en', $type['LID']);
            }
            assertSame(4, count(array_filter(\CEventMessage::$templates, static fn(array $template): bool =>
                $template['LID'] === ['s1']
            )));
            assertSame(4, count(array_filter(\CEventMessage::$templates, static fn(array $template): bool =>
                $template['LID'] === ['s2']
            )));
        },
        'current T-01/T-02 calls use configured contacts and Russian dates while HTML macros escape content' => static function (): void {
            createSqliteConnection();
            $today = notificationToday();
            $tomorrow = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
            Option::set('enplus.booking', 'issue_location', '<b>Тестовая стойка выдачи</b> & зона A');
            Option::set('enplus.booking', 'return_location', 'Тестовая стойка "Возврат"');
            Option::set('enplus.booking', 'contact_name', 'Ответственный <Admin>');
            Option::set('enplus.booking', 'contact_email', 'responsible@example.test');
            Option::set('enplus.booking', 'backup_email', 'backup@example.test');
            addNotificationUser(1, 'owner1@example.test');
            addNotificationUser(2, 'owner2@example.test');
            UserTable::update(1, ['NAME' => '<script>alert(1)</script>', 'LAST_NAME' => 'Владелец']);
            addNotificationBooking(501, 1, 'new', $today, $tomorrow);
            addNotificationBooking(502, 2, 'issued', $tomorrow, $today);

            NotificationAgent::run();

            assertSame(2, count(Event::$sent));
            $first = Event::$sent[0]['C_FIELDS'];
            $second = Event::$sent[1]['C_FIELDS'];
            assertSame(notificationTemplateDate($today), $first['DATE_FROM']);
            assertSame(notificationTemplateDate($today), $second['RETURN_DATE']);
            assertSame('<b>Тестовая стойка выдачи</b> & зона A', $first['ISSUE_LOCATION']);
            assertSame('Тестовая стойка "Возврат"', $second['RETURN_LOCATION']);
            assertSame('14:00–18:00', $first['ISSUE_WINDOW']);
            assertSame('до 12:00', $second['RETURN_DEADLINE']);
            assertSame('Ответственный <Admin>', $first['CONTACT_NAME']);
            assertSame('responsible@example.test', $first['CONTACT_EMAIL']);
            assertSame('backup@example.test', $first['BACKUP_EMAIL']);
            assertSame('backup@example.test', $first['ADMIN_EMAIL']);

            installMailTemplateDoubles();
            $renderedFirst = renderHtmlMailTemplate(mailTemplateByName('ENPLUS_T01')['MESSAGE'], $first);
            assertTrue(!str_contains($renderedFirst, '<script>'));
            assertTrue(!str_contains($renderedFirst, '<b>Тестовая стойка'));
            assertTrue(str_contains($renderedFirst, '&lt;script&gt;alert(1)&lt;/script&gt;'));
            assertTrue(str_contains($renderedFirst, '&lt;b&gt;Тестовая стойка выдачи&lt;/b&gt; &amp; зона A'));
            assertTrue(str_contains($renderedFirst, notificationTemplateDate($today)));
            assertTrue(str_contains($renderedFirst, 'responsible@example.test'));
            $renderedSecond = renderHtmlMailTemplate(mailTemplateByName('ENPLUS_T02')['MESSAGE'], $second);
            assertTrue(str_contains($renderedSecond, 'Тестовая стойка &quot;Возврат&quot;'));
            assertTrue(str_contains($renderedSecond, 'срок возврата сегодня'));
        },
        'empty OQ-4 settings remain explicit and never become invented production contacts' => static function (): void {
            createSqliteConnection();
            $today = notificationToday();
            $tomorrow = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
            addNotificationUser(1, 'owner1@example.test');
            addNotificationBooking(601, 1, 'new', $today, $tomorrow);

            NotificationAgent::run();

            $fields = Event::$sent[0]['C_FIELDS'];
            assertSame('[не указано в настройках модуля]', $fields['ISSUE_LOCATION']);
            assertSame('[не указано в настройках модуля]', $fields['RETURN_LOCATION']);
            assertSame('[не указано в настройках модуля]', $fields['CONTACT_NAME']);
            assertSame('', $fields['CONTACT_EMAIL']);
            assertSame('', $fields['BACKUP_EMAIL']);
            assertSame('', $fields['ADMIN_EMAIL']);
            assertTrue(!str_contains(json_encode($fields, JSON_THROW_ON_ERROR), 'ресепшн 5'));
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Mail templates unit: {$name}\n";
    }

    return count($tests);
}
