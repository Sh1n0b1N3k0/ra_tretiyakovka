<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Import\UnsupportedCalendarFormatException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\expectException;
use function Enplus\Tests\Unit\addClosedDate;
use function Enplus\Tests\Unit\calendarFixture;
use function Enplus\Tests\Unit\calendarImportService;

function runCalendarImportIntegrationTests(): int
{
    $tests = [
        'MySQL XML import matches TC-2001 and the unique index prevents duplicates' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            addClosedDate('2027-02-23');
            addClosedDate('2027-03-08');
            addClosedDate('2026-12-30');

            $preview = calendarImportService()->preview(calendarFixture('calendar.xml'));
            assertSame(5, $preview['found']);
            assertSame(3, $preview['new']);
            assertSame(2, $preview['existing']);
            assertSame(3, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());

            $applied = calendarImportService()->import(calendarFixture('calendar.xml'), true);
            $repeated = calendarImportService()->import(calendarFixture('calendar.xml'), true);
            assertSame(3, $applied['added']);
            assertSame(0, $repeated['added']);
            assertSame(6, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());
            assertSame(
                6,
                (int)$pdo->query('SELECT COUNT(DISTINCT CLOSED_DATE) FROM b_enplus_closed_date')->fetchColumn()
            );
            assertSame(
                3,
                (int)$pdo->query("SELECT COUNT(*) FROM b_enplus_closed_date WHERE SOURCE = 'import'")->fetchColumn()
            );
            $manual = $pdo->query(
                "SELECT SOURCE, NOTE FROM b_enplus_closed_date WHERE CLOSED_DATE = '2026-12-30'"
            )->fetch();
            assertSame('manual', $manual['SOURCE']);
        },
        'MySQL JSON/iCal imports are idempotent and malformed inputs never write' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            addClosedDate('2026-12-30');

            assertSame(3, calendarImportService()->import(calendarFixture('calendar.json'), true)['added']);
            assertSame(2, calendarImportService()->import(calendarFixture('calendar.ics'), true)['added']);
            assertSame(0, calendarImportService()->import(calendarFixture('calendar.json'), true)['added']);
            assertSame(0, calendarImportService()->import(calendarFixture('calendar.ics'), true)['added']);
            assertSame(6, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());

            foreach (['malformed.xml', 'malformed.json', 'malformed.ics', 'empty.xml', 'unsupported.txt'] as $fixture) {
                $exception = expectException(
                    static fn(): array => calendarImportService()->import(calendarFixture($fixture), true),
                    UnsupportedCalendarFormatException::class
                );
                assertTrue(str_contains($exception->getMessage(), 'Неподдерживаемый формат'));
            }
            assertSame(6, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());
            $manual = $pdo->query(
                "SELECT SOURCE FROM b_enplus_closed_date WHERE CLOSED_DATE = '2026-12-30'"
            )->fetch();
            assertSame('manual', $manual['SOURCE']);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Calendar MySQL: {$name}\n";
    }

    return count($tests);
}
