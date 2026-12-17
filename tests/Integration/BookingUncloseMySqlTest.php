<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Exception\InsufficientCardsException;
use PDOException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\expectException;
use function Enplus\Tests\Unit\createClosedUncloseFixture;
use function Enplus\Tests\Unit\createNonClosedUncloseFixture;
use function Enplus\Tests\Unit\uncloseState;

function runBookingUncloseIntegrationTests(): int
{
    $tests = [
        'MySQL unclose restores all dates once and repeat preserves the issued state' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $bookingId = createClosedUncloseFixture($pdo);

            mysqlService()->unclose($bookingId);

            $after = uncloseState($pdo, $bookingId);
            assertSame(BookingStatus::Issued->value, $after['booking']['STATUS']);
            assertTrue($after['booking']['RETURNED_AT'] === null);
            foreach ($after['stock'] as $stock) {
                assertSame(10, (int)$stock['TOTAL']);
                assertSame(4, (int)$stock['RESERVED']);
                assertSame(6, (int)$stock['AVAILABLE']);
            }
            $exception = expectException(static fn() => mysqlService()->unclose($bookingId), \DomainException::class);
            assertSame('WRONG_STATUS', $exception->getMessage());
            assertSame($after, uncloseState($pdo, $bookingId));
        },
        'MySQL cancelled is OPERATION_NOT_ALLOWED and new is WRONG_STATUS without stock changes' => static function (): void {
            foreach ([BookingStatus::Cancelled, BookingStatus::New] as $status) {
                $pdo = createMysqlConnection();
                resetMysqlSchema($pdo);
                $bookingId = createNonClosedUncloseFixture($pdo, $status);
                $before = uncloseState($pdo, $bookingId);

                $exception = expectException(static fn() => mysqlService()->unclose($bookingId), \DomainException::class);

                assertSame(
                    $status === BookingStatus::Cancelled ? 'OPERATION_NOT_ALLOWED' : 'WRONG_STATUS',
                    $exception->getMessage()
                );
                assertSame($before, uncloseState($pdo, $bookingId));
            }
        },
        'MySQL shortage on the second date leaves every stock row and closed status unchanged' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $bookingId = createClosedUncloseFixture($pdo);
            $pdo->exec("UPDATE b_enplus_card_stock SET RESERVED = 7, AVAILABLE = 3 WHERE STOCK_DATE = '2026-12-18'");
            $before = uncloseState($pdo, $bookingId);

            $exception = expectException(static fn() => mysqlService()->unclose($bookingId), InsufficientCardsException::class);

            assertSame('2026-12-18', $exception->stockDate);
            assertSame($before, uncloseState($pdo, $bookingId));
            assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE < 0')->fetchColumn());
        },
        'MySQL status failure rolls back all stock restoration and RETURNED_AT' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $bookingId = createClosedUncloseFixture($pdo);
            $before = uncloseState($pdo, $bookingId);
            $pdo->exec('DROP TRIGGER IF EXISTS fail_unclose_status_task124');
            $pdo->exec(
                "CREATE TRIGGER fail_unclose_status_task124 BEFORE UPDATE ON b_enplus_booking FOR EACH ROW
                 IF OLD.STATUS = 'closed' AND NEW.STATUS = 'issued' THEN
                     SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced unclose failure';
                 END IF"
            );

            try {
                expectException(static fn() => mysqlService()->unclose($bookingId), PDOException::class);
            } finally {
                $pdo->exec('DROP TRIGGER IF EXISTS fail_unclose_status_task124');
            }

            assertSame($before, uncloseState($pdo, $bookingId));
            assertTrue(!$pdo->inTransaction());
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking unclose MySQL: {$name}\n";
    }

    return count($tests);
}
