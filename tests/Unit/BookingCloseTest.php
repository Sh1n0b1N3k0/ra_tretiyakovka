<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Model\BookingTable;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Type\DateTime;
use DateTimeImmutable;
use DateTimeZone;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\fetchStock;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\insertStock;

function issuedBooking(array $dates, int $quantity): int
{
    $result = BookingTable::add([
        'USER_ID' => 10,
        'OWNER_ID' => 10,
        'DATE_FROM' => $dates[0],
        'DATE_TO' => $dates[count($dates) - 1],
        'RETURN_DATE' => '2026-12-21',
        'CARD_QTY' => $quantity,
        'STATUS' => 'issued',
        'ISSUED_AT' => new DateTime('2026-12-18 14:00:00'),
        'RESERVED_DATES' => json_encode($dates, JSON_THROW_ON_ERROR),
    ]);
    assertTrue($result->isSuccess());

    return $result->getId();
}

function seedIssuedCloseFixture(\PDO $pdo): int
{
    $dates = ['2026-12-17', '2026-12-18'];
    foreach ($dates as $date) {
        insertStock($pdo, $date, 10, 4, 6);
    }
    insertClosedDate($pdo, '2026-12-18');

    return issuedBooking($dates, 4);
}

function runBookingCloseUnitTests(): int
{
    $tests = [
        'TC-1201 R2 closes every date including ClosedDate and repeat is harmless' => static function (): void {
            $pdo = createSqliteConnection();
            $bookingId = seedIssuedCloseFixture($pdo);
            UserModel::$administrators = [100 => true];
            $before = time();

            $response = adminController(100)->closeAction($bookingId);

            assertSame('closed', $response['status']);
            $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
            assertSame('closed', $booking['STATUS']);
            assertTrue(!empty($booking['RETURNED_AT']));
            $returnedAt = new DateTimeImmutable($booking['RETURNED_AT'], new DateTimeZone('Europe/Moscow'));
            assertTrue($returnedAt->getTimestamp() >= $before - 2 && $returnedAt->getTimestamp() <= time() + 2);
            assertSame('Europe/Moscow', date_default_timezone_get());
            foreach (['2026-12-17', '2026-12-18'] as $date) {
                $stock = fetchStock($pdo, $date);
                assertSame(10, (int)$stock['TOTAL']);
                assertSame(0, (int)$stock['RESERVED']);
                assertSame(10, (int)$stock['AVAILABLE']);
            }
            assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());

            $exception = expectException(
                static fn(): array => adminController(100)->closeAction($bookingId),
                \DomainException::class
            );
            assertTrue(str_starts_with($exception->getMessage(), 'WRONG_STATUS'));
            $afterRepeat = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
            assertSame($booking['RETURNED_AT'], $afterRepeat['RETURNED_AT']);
            foreach (['2026-12-17', '2026-12-18'] as $date) {
                assertSame(0, (int)fetchStock($pdo, $date)['RESERVED']);
                assertSame(10, (int)fetchStock($pdo, $date)['AVAILABLE']);
            }
        },
        'R1 close returns 403 and admin.close log without business changes' => static function (): void {
            $pdo = createSqliteConnection();
            $bookingId = seedIssuedCloseFixture($pdo);
            UserModel::$administrators = [200 => false];
            $before = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();

            $exception = expectException(
                static fn(): array => adminController(200)->closeAction($bookingId),
                AccessDeniedException::class
            );

            assertSame(403, $exception->getCode());
            assertSame('issued', $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId)
                ->fetchColumn());
            assertSame($before, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
            $log = $pdo->query('SELECT * FROM b_enplus_access_log')->fetch();
            assertSame('admin.close', $log['ENDPOINT']);
            assertSame(200, (int)$log['USER_ID']);
        },
        'second-date UPDATE failure rolls back the first release and booking state' => static function (): void {
            $pdo = createSqliteConnection();
            $bookingId = seedIssuedCloseFixture($pdo);
            UserModel::$administrators = [100 => true];
            $before = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            $pdo->exec(
                "CREATE TRIGGER fail_second_close_date BEFORE UPDATE ON b_enplus_card_stock " .
                "WHEN OLD.STOCK_DATE = '2026-12-18' BEGIN SELECT RAISE(ABORT, 'forced close failure'); END"
            );

            expectException(
                static fn(): array => adminController(100)->closeAction($bookingId),
                \PDOException::class
            );

            $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
            assertSame('issued', $booking['STATUS']);
            assertTrue(empty($booking['RETURNED_AT']));
            assertSame($before, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking close unit: {$name}\n";
    }

    return count($tests);
}
