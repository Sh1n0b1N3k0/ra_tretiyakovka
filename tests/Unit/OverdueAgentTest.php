<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Agent\OverdueAgent;
use Beta\Enplus\Booking\Model\BookingTable;
use DateTimeImmutable;
use DateTimeZone;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\fetchStock;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\insertStock;

function overdueBooking(
    string $date,
    string $returnDate,
    string $status = 'issued',
    string $isOverdue = 'N',
    ?string $notificationDate = null,
    ?string $scheduledDate = null
): int {
    $result = BookingTable::add([
        'USER_ID' => 10,
        'OWNER_ID' => 10,
        'DATE_FROM' => $date,
        'DATE_TO' => $date,
        'RETURN_DATE' => $returnDate,
        'CARD_QTY' => 2,
        'STATUS' => $status,
        'IS_OVERDUE' => $isOverdue,
        'NOTIF_T03_DATE' => $notificationDate,
        'NOTIF_T03_SCHEDULED_DATE' => $scheduledDate,
        'RESERVED_DATES' => json_encode([$date], JSON_THROW_ON_ERROR),
    ]);
    assertTrue($result->isSuccess());

    return $result->getId();
}

function overdueNow(string $time): DateTimeImmutable
{
    return new DateTimeImmutable($time, new DateTimeZone('Europe/Moscow'));
}

function runOverdueAgentUnitTests(): int
{
    $tests = [
        'TC-1502 11:59 guard and 12:00 strict return-date boundary preserve stock' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-15', 8, 2, 6);
            insertStock($pdo, '2026-12-11', 8, 2, 6);
            $todayId = overdueBooking('2026-12-15', '2026-12-16');
            $overdueId = overdueBooking('2026-12-11', '2026-12-14');
            $newId = overdueBooking('2026-12-11', '2026-12-14', 'new');
            $stockBefore = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();

            OverdueAgent::run(overdueNow('2026-12-16 11:59:59'));
            assertSame('N', $pdo->query('SELECT IS_OVERDUE FROM b_enplus_booking WHERE ID = ' . $todayId)
                ->fetchColumn());
            assertSame('N', $pdo->query('SELECT IS_OVERDUE FROM b_enplus_booking WHERE ID = ' . $overdueId)
                ->fetchColumn());
            assertSame($stockBefore, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());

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
            assertSame('Europe/Moscow', date_default_timezone_get());

            $afterFirstRun = $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll();
            OverdueAgent::run(overdueNow('2026-12-16 12:01:00'));
            assertSame($afterFirstRun, $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll());
            assertSame($stockBefore, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
        },
        'existing planned or sent T-03 dates are never overwritten' => static function (): void {
            $pdo = createSqliteConnection();
            $plannedId = overdueBooking('2026-12-11', '2026-12-14', 'issued', 'N', null, '2027-01-15');
            $sentId = overdueBooking('2026-12-11', '2026-12-14', 'issued', 'Y', '2027-01-10');

            OverdueAgent::run(overdueNow('2026-12-16 12:00:00'));

            $planned = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $plannedId)->fetch();
            assertSame('Y', $planned['IS_OVERDUE']);
            assertSame('2027-01-15', $planned['NOTIF_T03_SCHEDULED_DATE']);
            $sent = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $sentId)->fetch();
            assertSame('Y', $sent['IS_OVERDUE']);
            assertSame('2027-01-10', $sent['NOTIF_T03_DATE']);
        },
        'TC-1501 next workday skips weekends and consecutive ClosedDate rows' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-17', 10, 4, 6);
            $bookingId = overdueBooking('2026-12-17', '2026-12-17');
            insertClosedDate($pdo, '2026-12-21');
            insertClosedDate($pdo, '2026-12-22');
            $stockBefore = fetchStock($pdo, '2026-12-17');

            OverdueAgent::run(overdueNow('2026-12-18 12:00:00'));

            $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
            assertSame('Y', $booking['IS_OVERDUE']);
            assertSame('2026-12-23', $booking['NOTIF_T03_SCHEDULED_DATE']);
            assertSame($stockBefore, fetchStock($pdo, '2026-12-17'));
        },
        'registration configures daily CAgent with inclusive 12:00 MSK start' => static function (): void {
            createSqliteConnection();
            \CAgent::reset();

            OverdueAgent::register();

            assertSame(1, count(\CAgent::$agents));
            $agent = reset(\CAgent::$agents);
            assertSame('Y', $agent['periodic']);
            assertSame(86400, $agent['interval']);
            \Enplus\Tests\assertTrue(preg_match('/^\d{2}\.\d{2}\.\d{4} 12:00:00$/', (string)$agent['next_exec']) === 1);
            assertSame('enplus.booking', $agent['module']);
            $install = file_get_contents(dirname(__DIR__, 2) . '/local/modules/enplus.booking/install/index.php');
            assertTrue(str_contains($install, 'OverdueAgent::register()'));
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Overdue unit: {$name}\n";
    }

    return count($tests);
}
