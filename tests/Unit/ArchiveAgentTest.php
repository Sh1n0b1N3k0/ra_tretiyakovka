<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Agent\ArchiveAgent;
use Beta\Enplus\Booking\Agent\OverdueAgent;
use Beta\Enplus\Booking\Model\BookingTable;
use Bitrix\Main\Config\Option;
use DateTimeImmutable;
use DateTimeZone;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\insertStock;

function archiveDates(string $dateFrom, string $dateTo): array
{
    $dates = [];
    $current = new DateTimeImmutable($dateFrom, new DateTimeZone('Europe/Moscow'));
    $last = new DateTimeImmutable($dateTo, new DateTimeZone('Europe/Moscow'));
    while ($current <= $last) {
        $dates[] = $current->format('Y-m-d');
        $current = $current->modify('+1 day');
    }

    return $dates;
}

function archiveBooking(string $dateFrom, string $dateTo, string $status = 'new'): int
{
    $result = BookingTable::add([
        'USER_ID' => 10,
        'OWNER_ID' => 10,
        'DATE_FROM' => $dateFrom,
        'DATE_TO' => $dateTo,
        'RETURN_DATE' => $dateTo,
        'CARD_QTY' => 2,
        'STATUS' => $status,
        'RESERVED_DATES' => json_encode(archiveDates($dateFrom, $dateTo), JSON_THROW_ON_ERROR),
    ]);
    assertTrue($result->isSuccess());

    return $result->getId();
}

function archiveNow(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-12-16 12:00:00', new DateTimeZone('Europe/Moscow'));
}

function runArchiveAgentUnitTests(): int
{
    $tests = [
        'DATE_TO threshold controls archive, other statuses and repeat are untouched' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-07', 10, 2, 8);
            insertStock($pdo, '2026-12-08', 10, 2, 8);
            insertStock($pdo, '2026-12-09', 10, 2, 8);
            $archived = archiveBooking('2026-12-07', '2026-12-08');
            $boundary = archiveBooking('2026-12-01', '2026-12-09');
            $otherStatuses = [];
            foreach (['issued', 'cancelled', 'closed', 'archived'] as $status) {
                $otherStatuses[$status] = archiveBooking('2026-12-07', '2026-12-08', $status);
            }

            ArchiveAgent::run(archiveNow());

            assertSame('archived', $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $archived)
                ->fetchColumn());
            assertSame('new', $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $boundary)
                ->fetchColumn());
            foreach (['2026-12-07', '2026-12-08'] as $date) {
                $stock = $pdo->query('SELECT * FROM b_enplus_card_stock WHERE STOCK_DATE = ' .
                    $pdo->quote($date))->fetch();
                assertSame(0, (int)$stock['RESERVED']);
                assertSame(10, (int)$stock['AVAILABLE']);
            }
            assertSame(2, (int)$pdo->query(
                "SELECT RESERVED FROM b_enplus_card_stock WHERE STOCK_DATE = '2026-12-09'"
            )->fetchColumn());
            foreach ($otherStatuses as $status => $id) {
                assertSame($status, $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $id)
                    ->fetchColumn());
            }

            $bookingSnapshot = $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll();
            $stockSnapshot = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            ArchiveAgent::run(archiveNow());
            assertSame($bookingSnapshot, $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll());
            $stockAfterRepeat = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            assertSame($stockSnapshot, $stockAfterRepeat);
        },
        'archive_days is configurable and daily OverdueAgent invokes archiving' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-12', 10, 2, 8);
            $bookingId = archiveBooking('2026-12-12', '2026-12-12');
            Option::set('enplus.booking', 'archive_days', 3);

            OverdueAgent::run(archiveNow());

            assertSame('archived', $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId)
                ->fetchColumn());
            assertSame(10, (int)$pdo->query(
                "SELECT AVAILABLE FROM b_enplus_card_stock WHERE STOCK_DATE = '2026-12-12'"
            )->fetchColumn());
            assertSame(0, (int)$pdo->query(
                "SELECT RESERVED FROM b_enplus_card_stock WHERE STOCK_DATE = '2026-12-12'"
            )->fetchColumn());
        },
        'second-date failure rolls back release, archive status and stock tuples' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-07', 10, 2, 8);
            insertStock($pdo, '2026-12-08', 10, 2, 8);
            $bookingId = archiveBooking('2026-12-07', '2026-12-08');
            $before = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            $pdo->exec(
                "CREATE TRIGGER fail_archive_date BEFORE UPDATE ON b_enplus_card_stock " .
                "WHEN OLD.STOCK_DATE = '2026-12-08' BEGIN SELECT RAISE(ABORT, 'forced archive failure'); END"
            );

            expectException(static fn() => ArchiveAgent::run(archiveNow()), \PDOException::class);

            assertSame('new', $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId)
                ->fetchColumn());
            assertSame($before, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Archive unit: {$name}\n";
    }

    return count($tests);
}
