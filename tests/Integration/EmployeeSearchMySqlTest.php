<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Agent\NotificationAgent;
use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\EmployeeSearchService;
use Bitrix\Main\Mail\Event;
use DateTimeImmutable;
use DateTimeZone;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\Unit\addEmployee;

function runEmployeeSearchIntegrationTests(): int
{
    $tests = [
        'MySQL D7 employee search matches owner data and excludes inactive rows' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            addEmployee(200, 'Тест', 'Иванов', 'owner@example.com', 'Третьяковская галерея');
            addEmployee(201, 'Другой', 'Сотрудник', 'other@example.com');
            addEmployee(202, 'Неактивный', 'Тест', 'inactive@example.com', 'Третьяковская галерея', 'N');
            $service = new EmployeeSearchService();

            assertSame(200, $service->search('Тест Иванов')['items'][0]['id']);
            assertSame(200, $service->search('Третьяковская')['items'][0]['id']);
            assertSame(1, count($service->search('Третьяковская')['items']));
            assertSame(200, $service->search('owner@example.com')['items'][0]['id']);
        },
        'MySQL T-01/T-02 delivery uses owner email when initiator differs' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            addEmployee(100, 'Admin', 'User', 'admin@example.com');
            addEmployee(200, 'Тест', 'Иванов', 'owner@example.com');
            $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow'));
            foreach ([
                ['new', $today->format('Y-m-d'), $today->modify('+1 day')->format('Y-m-d')],
                ['issued', $today->modify('-1 day')->format('Y-m-d'), $today->format('Y-m-d')],
            ] as $data) {
                BookingTable::add([
                    'USER_ID' => 100,
                    'OWNER_ID' => 200,
                    'DATE_FROM' => $data[1],
                    'DATE_TO' => $data[1],
                    'RETURN_DATE' => $data[2],
                    'CARD_QTY' => 2,
                    'STATUS' => $data[0],
                    'RESERVED_DATES' => json_encode([$data[1]], JSON_THROW_ON_ERROR),
                ]);
            }

            NotificationAgent::run();

            assertSame(2, count(Event::$sent));
            foreach (Event::$sent as $event) {
                assertSame('owner@example.com', $event['C_FIELDS']['EMAIL']);
                assertTrue($event['C_FIELDS']['EMAIL'] !== 'admin@example.com');
            }
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Employee MySQL: {$name}\n";
    }

    return count($tests);
}
