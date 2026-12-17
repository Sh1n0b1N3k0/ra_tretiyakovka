<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Diag\Debug;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\fetchStock;
use function Enplus\Tests\insertStock;

function service(): BookingService
{
    $service = ServiceLocator::getInstance()->get(BookingService::class);
    assertTrue($service instanceof BookingService);

    return $service;
}

function bookingData(string $dateFrom, string $dateTo, int $quantity): array
{
    return [
        'USER_ID' => 10,
        'OWNER_ID' => 10,
        'DATE_FROM' => $dateFrom,
        'DATE_TO' => $dateTo,
        'RETURN_DATE' => '2026-12-22',
        'CARD_QTY' => $quantity,
    ];
}

function runUnitTests(): int
{
    $tests = [
        'recalc updates AVAILABLE, verifies it and writes a stock log' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-20', 10, 4, 0);

            service()->recalcStock('2026-12-20', '2026-12-20');

            $stock = fetchStock($pdo, '2026-12-20');
            assertSame(6, (int)$stock['AVAILABLE']);
            assertSame(
                (int)$stock['TOTAL'] - (int)$stock['RESERVED'],
                (int)$stock['AVAILABLE']
            );
            assertSame(1, count(Debug::$records));
            assertSame('enplus_booking_stock', Debug::$records[0]['channel']);
            $log = json_decode(Debug::$records[0]['message'], true, 512, JSON_THROW_ON_ERROR);
            assertSame(0, $log['old_available']);
            assertSame(6, $log['available']);
        },
        'create, issue and close keep stock consistent in one transaction per operation' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-20', 6, 0, 6);
            insertStock($pdo, '2026-12-21', 6, 0, 6);

            $bookingId = service()->create(bookingData('2026-12-20', '2026-12-21', 2));
            foreach (['2026-12-20', '2026-12-21'] as $date) {
                $stock = fetchStock($pdo, $date);
                assertSame(2, (int)$stock['RESERVED']);
                assertSame(4, (int)$stock['AVAILABLE']);
            }

            service()->issue($bookingId);
            $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
            assertSame('issued', $booking['STATUS']);
            assertTrue(!empty($booking['ISSUED_AT']));
            assertSame(4, (int)fetchStock($pdo, '2026-12-20')['AVAILABLE']);

            service()->close($bookingId);
            $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
            assertSame('closed', $booking['STATUS']);
            assertTrue(!empty($booking['RETURNED_AT']));
            foreach (['2026-12-20', '2026-12-21'] as $date) {
                $stock = fetchStock($pdo, $date);
                assertSame(0, (int)$stock['RESERVED']);
                assertSame(6, (int)$stock['AVAILABLE']);
            }
        },
        'cancel releases every reserved date and recalculates AVAILABLE' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-20', 6, 0, 6);
            insertStock($pdo, '2026-12-21', 6, 0, 6);
            $bookingId = service()->create(bookingData('2026-12-20', '2026-12-21', 3));

            service()->cancel($bookingId);

            $booking = $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
            assertSame('cancelled', $booking['STATUS']);
            foreach (['2026-12-20', '2026-12-21'] as $date) {
                $stock = fetchStock($pdo, $date);
                assertSame(0, (int)$stock['RESERVED']);
                assertSame(6, (int)$stock['AVAILABLE']);
            }
        },
        'insufficient stock rolls back earlier reserved dates and the booking insert' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-20', 5, 0, 5);
            insertStock($pdo, '2026-12-21', 3, 0, 3);

            expectException(
                static fn(): int => service()->create(bookingData('2026-12-20', '2026-12-21', 5)),
                \DomainException::class
            );

            assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_booking')->fetchColumn());
            foreach (['2026-12-20' => 5, '2026-12-21' => 3] as $date => $available) {
                $stock = fetchStock($pdo, $date);
                assertSame(0, (int)$stock['RESERVED']);
                assertSame($available, (int)$stock['AVAILABLE']);
            }
        },
        'negative AVAILABLE rolls back earlier recalculated rows' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-20', 10, 2, 9);
            insertStock($pdo, '2026-12-21', 1, 2, 0);

            expectException(
                static fn() => service()->recalcStock('2026-12-20', '2026-12-21'),
                \DomainException::class
            );

            assertSame(9, (int)fetchStock($pdo, '2026-12-20')['AVAILABLE']);
            assertSame(0, (int)fetchStock($pdo, '2026-12-21')['AVAILABLE']);

            service()->recalcStock('2026-12-20', '2026-12-20');
            assertSame(8, (int)fetchStock($pdo, '2026-12-20')['AVAILABLE']);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Unit: {$name}\n";
    }

    return count($tests);
}
