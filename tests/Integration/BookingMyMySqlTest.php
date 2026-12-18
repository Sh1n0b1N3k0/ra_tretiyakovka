<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Model\BookingTable;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\insertStock;
use function Enplus\Tests\Unit\addMyBooking;
use function Enplus\Tests\Unit\bookingController;

function runBookingMyIntegrationTests(): int
{
    $tests = [
        'MySQL myList excludes foreign, cancelled, closed and archived rows without stock writes' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-17', 10, 2, 8);
            $before = $pdo->query('SELECT * FROM b_enplus_card_stock')->fetchAll();
            $first = addMyBooking(['USER_ID' => 100, 'STATUS' => 'issued', 'IS_OVERDUE' => 'Y']);
            $second = addMyBooking(['DATE_FROM' => '2026-12-18', 'CARD_QTY' => 4]);
            addMyBooking(['STATUS' => 'cancelled']);
            addMyBooking(['STATUS' => 'closed']);
            addMyBooking(['STATUS' => 'archived']);
            addMyBooking(['USER_ID' => 11, 'OWNER_ID' => 11]);

            $response = bookingController(10)->myListAction();

            assertSame([$first, $second], array_column($response['items'], 'id'));
            assertSame(true, $response['items'][0]['is_overdue']);
            assertSame(100, $response['items'][0]['initiator_id']);
            assertSame([], bookingController(100)->myListAction()['items']);
            assertSame($before, $pdo->query('SELECT * FROM b_enplus_card_stock')->fetchAll());
        },
        'MySQL OWNER_ID cancellation releases reserve and myList becomes empty' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-20', 10, 0, 10);
            $id = mysqlService()->create([
                'USER_ID' => 99, 'OWNER_ID' => 10, 'DATE_FROM' => '2026-12-20', 'DATE_TO' => '2026-12-20',
                'RETURN_DATE' => '2026-12-21', 'CARD_QTY' => 2,
            ]);
            assertSame(1, count(bookingController(10)->myListAction()['items']));

            bookingController(10)->cancelAction($id);

            assertSame([], bookingController(10)->myListAction()['items']);
            assertSame(0, (int)$pdo->query('SELECT RESERVED FROM b_enplus_card_stock')->fetchColumn());
            assertSame(10, (int)$pdo->query('SELECT AVAILABLE FROM b_enplus_card_stock')->fetchColumn());
        },
    ];
    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking my MySQL: {$name}\n";
    }
    return count($tests);
}
