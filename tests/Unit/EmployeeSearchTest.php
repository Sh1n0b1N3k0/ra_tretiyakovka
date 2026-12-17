<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Agent\NotificationAgent;
use Beta\Enplus\Booking\Controller\UserController;
use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\AdminBoardService;
use Beta\Enplus\Booking\Service\EmployeeSearchService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Mail\Event;
use Bitrix\Main\UserTable;
use DateTimeImmutable;
use DateTimeZone;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\insertStock;

function addEmployee(
    int $id,
    string $name,
    string $lastName,
    string $email,
    string $department = '',
    string $active = 'Y'
): void {
    $result = UserTable::add([
        'ID' => $id,
        'NAME' => $name,
        'LAST_NAME' => $lastName,
        'EMAIL' => $email,
        'LOGIN' => 'user' . $id,
        'ACTIVE' => $active,
        'WORK_COMPANY' => $department,
        'WORK_POSITION' => 'Сотрудник',
    ]);
    assertTrue($result->isSuccess());
}

function userController(int $userId): UserController
{
    $controller = new UserController();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function runEmployeeSearchUnitTests(): int
{
    $tests = [
        'D7 user search matches full name, email and department without inactive users' => static function (): void {
            createSqliteConnection();
            addEmployee(200, 'Тест', 'Иванов', 'owner@example.com', 'Третьяковская галерея');
            addEmployee(201, 'Другой', 'Сотрудник', 'other@example.com', 'Другое подразделение');
            addEmployee(202, 'Неактивный', 'Тест', 'inactive@example.com', 'Третьяковская галерея', 'N');
            $service = new EmployeeSearchService();

            $byName = $service->search('Тест Иванов');
            assertSame(1, count($byName['items']));
            assertSame(200, $byName['items'][0]['id']);
            assertSame('Тест Иванов (owner@example.com)', $byName['items'][0]['label']);
            assertSame(200, $service->search('owner@example.com')['items'][0]['id']);
            assertSame(200, $service->search('Третьяковская')['items'][0]['id']);
            assertSame([], $service->search('Т')['items']);
        },
        'production user.search action is R2, logs R1 and stays below 500 ms' => static function (): void {
            $pdo = createSqliteConnection();
            addEmployee(200, 'Тест', 'Иванов', 'owner@example.com');
            UserModel::$administrators = [100 => true, 200 => false];
            $controller = userController(100);
            $durations = [];

            for ($iteration = 0; $iteration < 20; $iteration++) {
                $started = hrtime(true);
                $response = $controller->searchAction('Тест');
                $durations[] = (hrtime(true) - $started) / 1_000_000;
                assertSame(200, $response['items'][0]['id']);
            }
            $maximum = max($durations);
            assertTrue($maximum < 500.0, sprintf('user.search took %.3f ms', $maximum));
            echo sprintf("PERF user.search unit: iterations=20 avg_ms=%.3f max_ms=%.3f limit_ms=500\n",
                array_sum($durations) / count($durations), $maximum);

            $exception = expectException(
                static fn(): array => userController(200)->searchAction('Тест'),
                AccessDeniedException::class
            );
            assertSame(403, $exception->getCode());
            assertSame('user.search', $pdo->query('SELECT ENDPOINT FROM b_enplus_access_log')->fetchColumn());
        },
        'OWNER_ID differs from USER_ID in create response, DB and admin board card' => static function (): void {
            $pdo = createSqliteConnection();
            addEmployee(100, 'Admin', 'User', 'admin@example.com');
            addEmployee(200, 'Тест', 'Иванов', 'owner@example.com');
            $date = nextBookingDate();
            insertStock($pdo, $date, 10, 0, 10);
            UserModel::$administrators = [100 => true];

            $created = createThroughController(100, $date, 2, 200);

            assertSame(200, $created['ownerId']);
            assertSame(100, $created['initiatorId']);
            $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $created['bookingId'])->fetch();
            assertSame(100, (int)$booking['USER_ID']);
            assertSame(200, (int)$booking['OWNER_ID']);
            assertSame([], Event::$sent);
            $board = (new AdminBoardService())->getBoard();
            $card = $board['new'][0];
            assertSame(200, $card['owner_id']);
            assertSame(100, $card['initiator_id']);
            assertSame('Тест Иванов', $card['owner_name']);
            assertSame('Admin User', $card['initiator_name']);
        },
        'T-01 and T-02 recipients are resolved from OWNER_ID not initiator USER_ID' => static function (): void {
            createSqliteConnection();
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
            assertSame(['ENPLUS_T01', 'ENPLUS_T02'], array_column(Event::$sent, 'EVENT_NAME'));
            foreach (Event::$sent as $event) {
                assertSame('owner@example.com', $event['C_FIELDS']['EMAIL']);
                assertTrue($event['C_FIELDS']['EMAIL'] !== 'admin@example.com');
            }
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Employee unit: {$name}\n";
    }

    return count($tests);
}
