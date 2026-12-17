<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Enum\BookingStatus;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\expectException;
use function Enplus\Tests\Unit\createUnissueFixture;
use function Enplus\Tests\Unit\unissueState;

function runBookingUnissueIntegrationTests(): int
{
    $tests = [
        'MySQL unissue clears only status metadata and preserves all stock columns' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $bookingId = createUnissueFixture($pdo);
            $before = unissueState($pdo, $bookingId);

            mysqlService()->unissue($bookingId);

            $after = unissueState($pdo, $bookingId);
            assertSame(BookingStatus::New->value, $after['booking']['STATUS']);
            assertTrue($after['booking']['ISSUED_AT'] === null);
            foreach (['USER_ID', 'OWNER_ID', 'DATE_FROM', 'DATE_TO', 'RETURN_DATE', 'CARD_QTY', 'RESERVED_DATES'] as $field) {
                assertSame($before['booking'][$field], $after['booking'][$field], $field);
            }
            assertSame($before['stock'], $after['stock']);
            assertSame(
                0,
                (int)$pdo->query(
                    'SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE <> TOTAL - RESERVED OR AVAILABLE < 0'
                )->fetchColumn()
            );
        },
        'MySQL unissue rejects new, cancelled and closed without changing booking or stock' => static function (): void {
            foreach ([BookingStatus::New, BookingStatus::Cancelled, BookingStatus::Closed] as $status) {
                $pdo = createMysqlConnection();
                resetMysqlSchema($pdo);
                $bookingId = createUnissueFixture($pdo, 10, 2, false);
                if ($status === BookingStatus::Cancelled) {
                    mysqlService()->cancel($bookingId);
                } elseif ($status === BookingStatus::Closed) {
                    mysqlService()->issue($bookingId);
                    mysqlService()->close($bookingId);
                }
                $before = unissueState($pdo, $bookingId);

                $exception = expectException(static fn() => mysqlService()->unissue($bookingId), \DomainException::class);

                assertSame('WRONG_STATUS', $exception->getMessage());
                assertSame($before, unissueState($pdo, $bookingId));
            }
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking unissue MySQL: {$name}\n";
    }

    return count($tests);
}
