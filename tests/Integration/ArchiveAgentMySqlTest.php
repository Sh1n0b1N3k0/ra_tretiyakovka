<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Agent\ArchiveAgent;
use Bitrix\Main\Config\Option;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\expectException;
use function Enplus\Tests\insertStock;
use function Enplus\Tests\Unit\archiveBooking;
use function Enplus\Tests\Unit\archiveNow;

function runArchiveAgentIntegrationTests(): int
{
    $tests = [
        'MySQL DATE_TO boundary releases once and repeat preserves every tuple' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-07', 10, 2, 8);
            insertStock($pdo, '2026-12-08', 10, 2, 8);
            insertStock($pdo, '2026-12-09', 10, 2, 8);
            $archived = archiveBooking('2026-12-07', '2026-12-08');
            $boundary = archiveBooking('2026-12-01', '2026-12-09');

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
                assertSame((int)$stock['TOTAL'] - (int)$stock['RESERVED'], (int)$stock['AVAILABLE']);
            }
            $bookingSnapshot = $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll();
            $stockSnapshot = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            ArchiveAgent::run(archiveNow());
            assertSame($bookingSnapshot, $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll());
            $stockAfterRepeat = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            assertSame($stockSnapshot, $stockAfterRepeat);
        },
        'MySQL changed archive_days option controls eligibility without code changes' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-12', 10, 2, 8);
            $bookingId = archiveBooking('2026-12-12', '2026-12-12');
            Option::set('enplus.booking', 'archive_days', 3);

            ArchiveAgent::run(archiveNow());

            assertSame('archived', $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId)
                ->fetchColumn());
            assertSame(10, (int)$pdo->query(
                "SELECT AVAILABLE FROM b_enplus_card_stock WHERE STOCK_DATE = '2026-12-12'"
            )->fetchColumn());
        },
        'MySQL second-date failure rolls back first release and archived status' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-07', 10, 2, 8);
            insertStock($pdo, '2026-12-08', 10, 2, 8);
            $bookingId = archiveBooking('2026-12-07', '2026-12-08');
            $before = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            $pdo->exec(
                "CREATE TRIGGER enplus_fail_archive BEFORE UPDATE ON b_enplus_card_stock FOR EACH ROW " .
                "IF OLD.STOCK_DATE = '2026-12-08' THEN " .
                "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced archive failure'; END IF"
            );

            expectException(static fn() => ArchiveAgent::run(archiveNow()), \PDOException::class);

            assertSame('new', $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId)
                ->fetchColumn());
            assertSame($before, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Archive MySQL: {$name}\n";
    }

    return count($tests);
}
