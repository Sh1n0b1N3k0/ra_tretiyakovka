<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Model\BookingTable;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\insertStock;

function addMyBooking(array $fields): int
{
    $result = BookingTable::add(array_merge([
        'USER_ID' => 10,
        'OWNER_ID' => 10,
        'DATE_FROM' => '2026-12-17',
        'DATE_TO' => '2026-12-17',
        'RETURN_DATE' => '2026-12-18',
        'CARD_QTY' => 2,
        'STATUS' => 'new',
        'CREATED_AT' => '2026-12-16 10:00:00',
        'IS_OVERDUE' => 'N',
        'RESERVED_DATES' => '["2026-12-17"]',
    ], $fields));
    assertTrue($result->isSuccess());

    return $result->getId();
}

function runBookingMyUnitTests(): int
{
    $tests = [
        'myList uses OWNER_ID, exact active statuses, deterministic order and complete MSK fields' => static function (): void {
            $pdo = createSqliteConnection();
            $issued = addMyBooking([
                'USER_ID' => 100, 'DATE_FROM' => '2026-12-17', 'STATUS' => 'issued', 'IS_OVERDUE' => 'Y',
            ]);
            $new = addMyBooking(['DATE_FROM' => '2026-12-18', 'CARD_QTY' => 4]);
            addMyBooking(['DATE_FROM' => '2026-12-16', 'STATUS' => 'cancelled']);
            addMyBooking(['DATE_FROM' => '2026-12-16', 'STATUS' => 'closed']);
            addMyBooking(['DATE_FROM' => '2026-12-16', 'STATUS' => 'archived']);
            addMyBooking(['USER_ID' => 11, 'OWNER_ID' => 11, 'STATUS' => 'new']);

            $response = bookingController(10)->myListAction();

            assertSame([$issued, $new], array_column($response['items'], 'id'));
            assertSame('issued', $response['items'][0]['status']);
            assertSame(true, $response['items'][0]['is_overdue']);
            assertSame(false, $response['items'][0]['can_cancel']);
            assertSame(100, $response['items'][0]['initiator_id']);
            assertSame(10, $response['items'][0]['owner_id']);
            assertSame('Выдано', $response['items'][0]['status_title']);
            assertSame('Новая', $response['items'][1]['status_title']);
            assertSame(4, $response['items'][1]['card_qty']);
            assertSame(true, $response['items'][1]['can_cancel']);
            assertSame('+03:00', (new \DateTimeImmutable($response['server_time']))->format('P'));
            assertSame('+03:00', (new \DateTimeImmutable($response['items'][0]['created_at']))->format('P'));
            assertSame([], bookingController(100)->myListAction()['items']);
            assertSame(6, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_booking')->fetchColumn());
        },
        'owner can cancel an administrator-created booking while foreign R1 remains denied' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [200 => false];
            insertStock($pdo, '2026-12-20', 10, 0, 10);
            $bookingId = service()->create([
                'USER_ID' => 99, 'OWNER_ID' => 10, 'DATE_FROM' => '2026-12-20', 'DATE_TO' => '2026-12-20',
                'RETURN_DATE' => '2026-12-21', 'CARD_QTY' => 2,
            ]);

            expectException(static fn(): array => bookingController(200)->cancelAction($bookingId), AccessDeniedException::class);
            $response = bookingController(10)->cancelAction($bookingId);

            assertSame('cancelled', $response['status']);
            assertSame(0, (int)$pdo->query('SELECT RESERVED FROM b_enplus_card_stock')->fetchColumn());
            assertSame([], bookingController(10)->myListAction()['items']);
            assertSame('booking.cancel', $pdo->query('SELECT ENDPOINT FROM b_enplus_access_log')->fetchColumn());
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking my unit: {$name}\n";
    }

    return count($tests);
}
