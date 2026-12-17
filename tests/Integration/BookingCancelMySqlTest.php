<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Agent\BookingAgent;
use Beta\Enplus\Booking\Enum\BookingStatus;
use PDO;
use PDOException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\expectException;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\insertStock;
use function Enplus\Tests\Unit\assertCancelStock;

function createMysqlCancelFixture(PDO $pdo, array $dates, int $quantity): int
{
    foreach ($dates as $date) {
        insertStock($pdo, $date, 10, 0, 10);
    }

    $bookingId = mysqlService()->create([
        'USER_ID' => 907031,
        'OWNER_ID' => 907031,
        'DATE_FROM' => $dates[0],
        'DATE_TO' => $dates[count($dates) - 1],
        'RETURN_DATE' => '2026-12-29',
        'CARD_QTY' => $quantity,
    ]);
    BookingAgent::schedule($bookingId);

    return $bookingId;
}

function runBookingCancelIntegrationTests(): int
{
    $tests = [
        'MySQL cancel releases all dates with full invariant and repeat cancel changes nothing' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $dates = ['2026-12-21', '2026-12-22', '2026-12-23'];
            insertClosedDate($pdo, '2026-12-22');
            $bookingId = createMysqlCancelFixture($pdo, $dates, 6);
            assertCancelStock($pdo, $dates, 10, 6);

            mysqlService()->cancel($bookingId);

            assertSame(BookingStatus::Cancelled->value, $pdo->query(
                'SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId
            )->fetchColumn());
            assertCancelStock($pdo, $dates, 10, 0);
            assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());
            assertSame([], \CAgent::$agents);
            assertSame(
                0,
                (int)$pdo->query(
                    'SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE <> TOTAL - RESERVED OR AVAILABLE < 0'
                )->fetchColumn()
            );

            $beforeRepeat = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            $exception = expectException(static fn() => mysqlService()->cancel($bookingId), \DomainException::class);
            assertSame('WRONG_STATUS', $exception->getMessage());
            assertSame($beforeRepeat, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
        },
        'MySQL status update failure rolls back every earlier stock release' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $dates = ['2026-12-20', '2026-12-21', '2026-12-22'];
            $bookingId = createMysqlCancelFixture($pdo, $dates, 3);
            $before = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            $pdo->exec('DROP TRIGGER IF EXISTS fail_cancel_status_task113');
            $pdo->exec(
                "CREATE TRIGGER fail_cancel_status_task113 BEFORE UPDATE ON b_enplus_booking FOR EACH ROW
                 IF NEW.STATUS = 'cancelled' THEN
                     SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced status failure';
                 END IF"
            );

            try {
                expectException(static fn() => mysqlService()->cancel($bookingId), PDOException::class);
            } finally {
                $pdo->exec('DROP TRIGGER IF EXISTS fail_cancel_status_task113');
            }

            assertSame($before, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
            assertSame(BookingStatus::New->value, $pdo->query(
                'SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId
            )->fetchColumn());
            assertCancelStock($pdo, $dates, 10, 3);
            assertSame(1, count(\CAgent::$agents));
            assertTrue(!$pdo->inTransaction());
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking cancel MySQL: {$name}\n";
    }

    return count($tests);
}
