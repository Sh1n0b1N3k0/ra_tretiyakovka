<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Enum\BookingStatus;
use PDO;
use PDOException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\expectException;
use function Enplus\Tests\Unit\assertOnlyRestoreStatusChanged;
use function Enplus\Tests\Unit\restoreBookingFixture;
use function Enplus\Tests\Unit\restoreState;
use function Enplus\Tests\Unit\seedRestoreStock;

function assertRestoreStockInvariant(PDO $pdo): void
{
    assertSame(
        0,
        (int)$pdo->query(
            'SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE <> TOTAL - RESERVED OR AVAILABLE < 0'
        )->fetchColumn()
    );
}

function runBookingRestoreIntegrationTests(): int
{
    $tests = [
        'MySQL past archived booking changes only STATUS and repeat preserves every tuple' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $dates = ['2026-12-01', '2026-12-02'];
            seedRestoreStock($pdo, $dates);
            $bookingId = restoreBookingFixture($pdo, BookingStatus::Archived, $dates);
            $before = restoreState($pdo, $bookingId);

            mysqlService()->restore($bookingId);

            $after = restoreState($pdo, $bookingId);
            assertOnlyRestoreStatusChanged($before, $after, true);
            assertRestoreStockInvariant($pdo);
            $exception = expectException(static fn() => mysqlService()->restore($bookingId), \DomainException::class);
            assertSame('WRONG_STATUS', $exception->getMessage());
            assertSame($after, restoreState($pdo, $bookingId));
            assertRestoreStockInvariant($pdo);
        },
        'MySQL future archived booking does not reserve stock or schedule an agent' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $dates = ['2027-02-10', '2027-02-11'];
            seedRestoreStock($pdo, $dates);
            $bookingId = restoreBookingFixture($pdo, BookingStatus::Archived, $dates);
            $before = restoreState($pdo, $bookingId);

            mysqlService()->restore($bookingId);

            $after = restoreState($pdo, $bookingId);
            assertOnlyRestoreStatusChanged($before, $after, true);
            foreach ($after['stock'] as $stock) {
                assertSame(0, (int)$stock['RESERVED']);
                assertSame(10, (int)$stock['AVAILABLE']);
            }
            assertSame([], \CAgent::$agents);
            assertRestoreStockInvariant($pdo);
        },
        'MySQL non-archived statuses return WRONG_STATUS with exact booking and stock snapshots' => static function (): void {
            foreach ([
                BookingStatus::New,
                BookingStatus::Issued,
                BookingStatus::Cancelled,
                BookingStatus::Closed,
                BookingStatus::Overdue,
            ] as $status) {
                $pdo = createMysqlConnection();
                resetMysqlSchema($pdo);
                $dates = ['2026-12-01', '2026-12-02'];
                seedRestoreStock($pdo, $dates);
                $bookingId = restoreBookingFixture($pdo, $status, $dates);
                $before = restoreState($pdo, $bookingId);

                $exception = expectException(static fn() => mysqlService()->restore($bookingId), \DomainException::class);

                assertSame('WRONG_STATUS', $exception->getMessage());
                assertSame($before, restoreState($pdo, $bookingId));
                assertRestoreStockInvariant($pdo);
            }
        },
        'MySQL status UPDATE failure rolls back to the exact archived tuple' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $dates = ['2026-12-01', '2026-12-02'];
            seedRestoreStock($pdo, $dates);
            $bookingId = restoreBookingFixture($pdo, BookingStatus::Archived, $dates);
            $before = restoreState($pdo, $bookingId);
            $pdo->exec(
                "CREATE TRIGGER fail_restore_status_task135 BEFORE UPDATE ON b_enplus_booking FOR EACH ROW
                 IF OLD.STATUS = 'archived' AND NEW.STATUS = 'new' THEN
                     SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced restore failure';
                 END IF"
            );

            try {
                expectException(static fn() => mysqlService()->restore($bookingId), PDOException::class);
            } finally {
                $pdo->exec('DROP TRIGGER IF EXISTS fail_restore_status_task135');
            }

            assertSame($before, restoreState($pdo, $bookingId));
            assertTrue(!$pdo->inTransaction());
            assertRestoreStockInvariant($pdo);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking restore MySQL: {$name}\n";
    }

    return count($tests);
}
