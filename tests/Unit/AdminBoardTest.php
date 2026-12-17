<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Controller\BookingController;
use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\AdminBoardService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\UserTable;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;

function addAdminBoardUser(int $id, string $name, string $email): void
{
    UserTable::add([
        'ID' => $id,
        'NAME' => $name,
        'LAST_NAME' => 'Owner',
        'EMAIL' => $email,
        'LOGIN' => 'user' . $id,
    ]);
}

function addAdminBoardBooking(
    int $id,
    string $status,
    string $dateFrom,
    string $returnDate,
    string $updatedAt,
    int $ownerId = 10,
    int $initiatorId = 11,
    string $isOverdue = 'N'
): void {
    BookingTable::add([
        'ID' => $id,
        'USER_ID' => $initiatorId,
        'OWNER_ID' => $ownerId,
        'DATE_FROM' => $dateFrom,
        'DATE_TO' => $dateFrom,
        'RETURN_DATE' => $returnDate,
        'CARD_QTY' => 4,
        'STATUS' => $status,
        'ISSUED_AT' => $status === 'new' ? null : '2026-12-16 14:30:00',
        'RETURNED_AT' => $status === 'closed' ? '2026-12-21 11:30:00' : null,
        'IS_OVERDUE' => $isOverdue,
        'CREATED_AT' => '2026-12-16 09:00:00',
        'UPDATED_AT' => $updatedAt,
        'RESERVED_DATES' => json_encode([$dateFrom]),
    ]);
}

function runAdminBoardUnitTests(): int
{
    $tests = [
        'D7 board returns complete cards and exact new/issued/done sorting' => static function (): void {
            createSqliteConnection();
            addAdminBoardUser(10, 'Ivan', 'owner@example.test');
            addAdminBoardUser(11, 'Admin', 'initiator@example.test');
            addAdminBoardBooking(2, 'new', '2026-12-20', '2026-12-23', '2026-12-16 10:00:00');
            addAdminBoardBooking(1, 'new', '2026-12-19', '2026-12-22', '2026-12-16 10:01:00');
            addAdminBoardBooking(4, 'issued', '2026-12-17', '2026-12-23', '2026-12-16 10:02:00');
            addAdminBoardBooking(3, 'issued', '2026-12-17', '2026-12-22', '2026-12-16 10:03:00', isOverdue: 'Y');
            addAdminBoardBooking(5, 'closed', '2026-12-17', '2026-12-21', '2026-12-16 10:04:00');
            addAdminBoardBooking(6, 'cancelled', '2026-12-17', '2026-12-21', '2026-12-16 11:00:00');
            addAdminBoardBooking(7, 'archived', '2026-12-17', '2026-12-21', '2026-12-16 12:00:00');

            $board = (new AdminBoardService())->getBoard();

            assertSame([1, 2], array_column($board['new'], 'id'));
            assertSame([3, 4], array_column($board['issued'], 'id'));
            assertSame([6, 5], array_column($board['done'], 'id'));
            $card = $board['new'][0];
            assertSame('Ivan Owner', $card['owner_name']);
            assertSame('owner@example.test', $card['owner_email']);
            assertSame('Admin Owner', $card['initiator_name']);
            assertSame('initiator@example.test', $card['initiator_email']);
            assertSame('2026-12-19', $card['date_from']);
            assertSame('2026-12-22', $card['return_date']);
            assertSame(4, $card['card_qty']);
            assertSame('2026-12-16T09:00:00+03:00', $card['created_at']);
            assertSame($card['created_at'], $card['createdAt']);
            assertSame(true, $card['is_sla_overdue']);
            assertSame(false, $board['issued'][0]['is_sla_overdue']);
            assertSame(true, $board['issued'][0]['is_overdue']);
            assertSame(true, $board['issued'][0]['isOverdue']);
            assertSame(false, $board['issued'][1]['is_overdue']);
            assertSame(false, $card['is_overdue']);
            assertSame(false, $board['done'][0]['is_overdue']);
            assertSame(false, $board['done'][0]['is_sla_overdue']);
            assertTrue(str_ends_with($board['server_time'], '+03:00'));
            assertSame('2026-12-16T14:30:00+03:00', $board['issued'][0]['issued_at']);
            assertSame('2026-12-21T11:30:00+03:00', $board['done'][1]['returned_at']);
        },
        'booking.adminList allows R2 and rejects R1 with HTTP 403 and AccessLog' => static function (): void {
            createSqliteConnection();
            UserModel::$administrators = [100 => true, 200 => false];
            $controller = new BookingController();
            $controller->setCurrentUser(new CurrentUser(100));

            $board = $controller->adminListAction();
            assertSame([], $board['new']);
            assertSame([], $board['issued']);
            assertSame([], $board['done']);
            assertTrue(str_ends_with($board['server_time'], '+03:00'));
            assertTrue(isset($controller->configureActions()['adminList']));

            $controller->setCurrentUser(new CurrentUser(200));
            try {
                $controller->adminListAction();
                throw new \RuntimeException('R1 adminList did not fail');
            } catch (AccessDeniedException $exception) {
                assertSame(403, $exception->getCode());
            }

            assertSame(403, Context::getCurrent()->getResponse()->status);
            $pdo = \Bitrix\Main\Application::getConnection()->getPdo();
            $log = $pdo->query('SELECT * FROM b_enplus_access_log')->fetch();
            assertSame(200, (int)$log['USER_ID']);
            assertSame('booking.adminList', $log['ENDPOINT']);
            assertTrue($log['LOG_TIME'] !== '');
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Admin board unit: {$name}\n";
    }

    return count($tests);
}
