<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Exception\InsufficientCardsException;
use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\ReservationService;
use Bitrix\Main\DI\ServiceLocator;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\fetchStock;
use function Enplus\Tests\insertStock;

function reservationService(): ReservationService
{
    $service = ServiceLocator::getInstance()->get(ReservationService::class);
    assertTrue($service instanceof ReservationService);

    return $service;
}

function reservationBooking(array $dates, int $quantity): int
{
    $result = BookingTable::add([
        'USER_ID' => 10,
        'OWNER_ID' => 10,
        'DATE_FROM' => $dates[0],
        'DATE_TO' => $dates[count($dates) - 1],
        'RETURN_DATE' => '2026-12-29',
        'CARD_QTY' => $quantity,
        'STATUS' => 'new',
        'RESERVED_DATES' => json_encode($dates, JSON_THROW_ON_ERROR),
    ]);
    assertTrue($result->isSuccess());

    return $result->getId();
}

function runReservationUnitTests(): int
{
    $tests = [
        'standalone reserve commits AVAILABLE and RESERVED together with the invariant' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-20', 5, 1, 4);
            insertStock($pdo, '2026-12-21', 5, 1, 4);
            $dates = ['2026-12-20', '2026-12-21'];
            $bookingId = reservationBooking($dates, 2);

            reservationService()->reserve($bookingId, $dates, 2);

            assertTrue(!$pdo->inTransaction());
            foreach ($dates as $date) {
                $stock = fetchStock($pdo, $date);
                assertSame(3, (int)$stock['RESERVED']);
                assertSame(2, (int)$stock['AVAILABLE']);
                assertSame(
                    (int)$stock['TOTAL'] - (int)$stock['RESERVED'],
                    (int)$stock['AVAILABLE']
                );
            }
        },
        'TC-0802 insufficient second date rolls back every stock column exactly' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-20', 5, 0, 5);
            insertStock($pdo, '2026-12-21', 3, 0, 3);
            $dates = ['2026-12-20', '2026-12-21'];
            $bookingId = reservationBooking($dates, 5);
            $before = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();

            $exception = expectException(
                static fn() => reservationService()->reserve($bookingId, $dates, 5),
                InsufficientCardsException::class
            );

            assertSame('2026-12-21', $exception->stockDate);
            assertSame(3, $exception->available);
            assertSame(5, $exception->requested);
            $after = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            assertSame($before, $after);
            assertTrue(!$pdo->inTransaction());
        },
        'a missing stock date prevents updates on earlier dates' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-20', 5, 0, 5);
            $dates = ['2026-12-20', '2026-12-21'];
            $bookingId = reservationBooking($dates, 1);

            expectException(
                static fn() => reservationService()->reserve($bookingId, $dates, 1),
                \RuntimeException::class
            );

            $stock = fetchStock($pdo, '2026-12-20');
            assertSame(0, (int)$stock['RESERVED']);
            assertSame(5, (int)$stock['AVAILABLE']);
        },
        'TC-0801 last six cards allow one reservation and reject the next' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-20', 6, 0, 6);
            $dates = ['2026-12-20'];
            $first = reservationBooking($dates, 6);
            $second = reservationBooking($dates, 6);

            reservationService()->reserve($first, $dates, 6);
            expectException(
                static fn() => reservationService()->reserve($second, $dates, 6),
                InsufficientCardsException::class
            );

            $stock = fetchStock($pdo, '2026-12-20');
            assertSame(6, (int)$stock['RESERVED']);
            assertSame(0, (int)$stock['AVAILABLE']);
        },
        'booking/date/quantity mismatch is rejected before locking stock updates' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-20', 6, 0, 6);
            $dates = ['2026-12-20'];
            $bookingId = reservationBooking($dates, 2);

            expectException(
                static fn() => reservationService()->reserve($bookingId, $dates, 1),
                \InvalidArgumentException::class
            );

            $stock = fetchStock($pdo, '2026-12-20');
            assertSame(0, (int)$stock['RESERVED']);
            assertSame(6, (int)$stock['AVAILABLE']);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Reservation unit: {$name}\n";
    }

    return count($tests);
}
