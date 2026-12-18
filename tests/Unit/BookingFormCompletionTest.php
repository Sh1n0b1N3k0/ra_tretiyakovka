<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use function Enplus\Tests\assertSame;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\insertStock;

function runBookingFormCompletionUnitTests(): int
{
    $tests = [
        'production calcDeadline applies Friday, weekend and ClosedDate rules before confirmation' => static function (): void {
            $pdo = createSqliteConnection();
            insertClosedDate($pdo, '2026-12-21');

            $response = bookingController(10)->calcDeadlineAction('2026-12-18', '2026-12-18');

            assertSame('2026-12-22', $response['return_date']);
        },
        'production reset clears only the current draft and never cancels new or foreign bookings' => static function (): void {
            $pdo = createSqliteConnection();
            $date = nextBookingDate();
            insertStock($pdo, $date, 10, 0, 10);
            $created = createThroughController(10, $date);
            $other = createThroughController(11, $date);
            $before = $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll();
            $_SESSION['enplus.booking.draft'] = [
                10 => ['form-A' => ['draft'], 'form-B' => ['keep']],
                11 => ['form-A' => ['foreign']],
            ];

            $response = bookingController(10)->resetAction('form-A');

            assertSame(true, $response['reset']);
            assertSame($before, $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll());
            assertSame(['keep'], $_SESSION['enplus.booking.draft'][10]['form-B']);
            assertSame(['foreign'], $_SESSION['enplus.booking.draft'][11]['form-A']);
            assertSame('new', $created['status']);
            assertSame('new', $other['status']);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking form completion unit: {$name}\n";
    }

    return count($tests);
}
