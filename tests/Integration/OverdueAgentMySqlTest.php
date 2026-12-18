<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Agent\OverdueAgent;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\insertStock;
use function Enplus\Tests\Unit\overdueBooking;
use function Enplus\Tests\Unit\overdueNow;

function runOverdueAgentIntegrationTests(): int
{
    $tests = [
        'MySQL 11:59/12:00 boundaries, strict dates, stock and idempotent rerun' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-15', 8, 2, 6);
            insertStock($pdo, '2026-12-11', 8, 2, 6);
            $todayId = overdueBooking('2026-12-15', '2026-12-16');
            $overdueId = overdueBooking('2026-12-11', '2026-12-14');
            $newId = overdueBooking('2026-12-11', '2026-12-14', 'new');
            $stockBefore = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();

            OverdueAgent::run(overdueNow('2026-12-16 11:59:59'));
            assertSame('N', $pdo->query('SELECT IS_OVERDUE FROM b_enplus_booking WHERE ID = ' . $overdueId)
                ->fetchColumn());
            OverdueAgent::run(overdueNow('2026-12-16 12:00:00'));

            $today = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $todayId)->fetch();
            $overdue = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $overdueId)->fetch();
            assertSame('N', $today['IS_OVERDUE']);
            assertTrue($today['NOTIF_T03_DATE'] === null);
            assertSame('Y', $overdue['IS_OVERDUE']);
            assertSame('2026-12-17', $overdue['NOTIF_T03_SCHEDULED_DATE']);
            assertSame('N', $pdo->query('SELECT IS_OVERDUE FROM b_enplus_booking WHERE ID = ' . $newId)
                ->fetchColumn());
            assertSame($stockBefore, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());

            $afterFirstRun = $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll();
            OverdueAgent::run(overdueNow('2026-12-16 12:01:00'));
            assertSame($afterFirstRun, $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll());
            assertSame($stockBefore, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
        },
        'MySQL workday and existing T-03 dates stay stable without stock writes' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-17', 10, 4, 6);
            $bookingId = overdueBooking('2026-12-17', '2026-12-17');
            $plannedId = overdueBooking('2026-12-11', '2026-12-14', 'issued', 'N', null, '2027-01-15');
            insertClosedDate($pdo, '2026-12-21');
            insertClosedDate($pdo, '2026-12-22');
            $stockBefore = $pdo->query('SELECT * FROM b_enplus_card_stock')->fetchAll();

            OverdueAgent::run(overdueNow('2026-12-18 12:00:00'));

            $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
            assertSame('Y', $booking['IS_OVERDUE']);
            assertSame('2026-12-23', $booking['NOTIF_T03_SCHEDULED_DATE']);
            $planned = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $plannedId)->fetch();
            assertSame('Y', $planned['IS_OVERDUE']);
            assertSame('2027-01-15', $planned['NOTIF_T03_SCHEDULED_DATE']);
            assertSame($stockBefore, $pdo->query('SELECT * FROM b_enplus_card_stock')->fetchAll());
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Overdue MySQL: {$name}\n";
    }

    return count($tests);
}
