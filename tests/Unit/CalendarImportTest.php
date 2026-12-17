<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Import\IcalParser;
use Beta\Enplus\Booking\Import\JsonCalendarParser;
use Beta\Enplus\Booking\Import\UnsupportedCalendarFormatException;
use Beta\Enplus\Booking\Import\XmlCalendarParser;
use Beta\Enplus\Booking\Model\ClosedDateTable;
use Beta\Enplus\Booking\Service\CalendarImportService;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Type\DateTime;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;

function calendarFixture(string $name): string
{
    $content = file_get_contents(dirname(__DIR__) . '/Fixtures/Calendar/' . $name);
    assertTrue(is_string($content), "Fixture not found: {$name}");

    return $content;
}

function calendarImportService(): CalendarImportService
{
    $service = ServiceLocator::getInstance()->get(CalendarImportService::class);
    assertTrue($service instanceof CalendarImportService);

    return $service;
}

function addClosedDate(string $date, string $source = 'manual'): void
{
    $result = ClosedDateTable::add([
        'CLOSED_DATE' => $date,
        'SOURCE' => $source,
        'CREATED_AT' => new DateTime(),
    ]);
    assertTrue($result->isSuccess());
}

function runCalendarImportUnitTests(): int
{
    $tests = [
        'real XML JSON and iCal fixtures parse non-working dates without duplicates' => static function (): void {
            createSqliteConnection();
            $xml = new XmlCalendarParser();
            $json = new JsonCalendarParser();
            $ical = new IcalParser();

            assertSame(
                ['2027-01-01', '2027-01-07', '2027-01-08', '2027-02-23', '2027-03-08'],
                $xml->parse(calendarFixture('calendar.xml'))
            );
            assertSame(
                ['2027-04-30', '2027-05-01', '2027-05-09'],
                $json->parse(calendarFixture('calendar.json'))
            );
            assertSame(['2027-06-12', '2027-11-04'], $ical->parse(calendarFixture('calendar.ics')));
        },
        'TC-2001 preview and apply add three dates, preserve manual rows and skip repeats' => static function (): void {
            $pdo = createSqliteConnection();
            addClosedDate('2027-02-23');
            addClosedDate('2027-03-08');
            addClosedDate('2026-12-30');
            $beforePreview = (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn();

            $preview = calendarImportService()->preview(calendarFixture('calendar.xml'));
            assertSame(5, $preview['found']);
            assertSame(3, $preview['new']);
            assertSame(2, $preview['existing']);
            assertSame(0, $preview['added']);
            assertSame($beforePreview, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());

            $applied = calendarImportService()->import(calendarFixture('calendar.xml'), true);
            assertSame(3, $applied['added']);
            assertTrue($applied['applied']);
            assertSame(6, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());
            assertSame(
                3,
                (int)$pdo->query("SELECT COUNT(*) FROM b_enplus_closed_date WHERE SOURCE = 'import'")->fetchColumn()
            );
            $manual = $pdo->query("SELECT SOURCE FROM b_enplus_closed_date WHERE CLOSED_DATE = '2026-12-30'")
                ->fetch();
            assertSame('manual', $manual['SOURCE']);

            $repeated = calendarImportService()->import(calendarFixture('calendar.xml'), true);
            assertSame(0, $repeated['added']);
            assertSame(0, $repeated['new']);
            assertSame(5, $repeated['existing']);
            assertSame(6, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());
        },
        'JSON and iCal imports are also idempotent and use SOURCE=import' => static function (): void {
            $pdo = createSqliteConnection();

            $json = calendarImportService()->import(calendarFixture('calendar.json'), true);
            $jsonRepeat = calendarImportService()->import(calendarFixture('calendar.json'), true);
            $ical = calendarImportService()->import(calendarFixture('calendar.ics'), true);
            $icalRepeat = calendarImportService()->import(calendarFixture('calendar.ics'), true);

            assertSame(3, $json['added']);
            assertSame(0, $jsonRepeat['added']);
            assertSame(2, $ical['added']);
            assertSame(0, $icalRepeat['added']);
            assertSame(5, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());
            assertSame(
                5,
                (int)$pdo->query("SELECT COUNT(*) FROM b_enplus_closed_date WHERE SOURCE = 'import'")->fetchColumn()
            );
        },
        'malformed empty and unsupported fixtures return one clear error without writes' => static function (): void {
            $pdo = createSqliteConnection();
            addClosedDate('2026-12-30');
            $fixtures = ['malformed.xml', 'malformed.json', 'malformed.ics', 'empty.xml', 'unsupported.txt'];

            foreach ($fixtures as $fixture) {
                $exception = expectException(
                    static fn(): array => calendarImportService()->import(calendarFixture($fixture), true),
                    UnsupportedCalendarFormatException::class
                );
                assertSame('Неподдерживаемый формат файла. Допустимы: XML, JSON, iCal', $exception->getMessage());
            }
            assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());
        },
        'XML attributes and empty JSON calendars are validated consistently' => static function (): void {
            createSqliteConnection();
            $xml = '<Calendar><CalendarItem Date="2027-08-15" DayType="1"/></Calendar>';
            assertSame(['2027-08-15'], (new XmlCalendarParser())->parse($xml));
            expectException(
                static fn(): array => (new JsonCalendarParser())->parse('{"days":[]}'),
                UnsupportedCalendarFormatException::class
            );
        },
        'ServiceLocator resolves the import service and all native parsers' => static function (): void {
            createSqliteConnection();
            $locator = ServiceLocator::getInstance();
            assertTrue($locator->get(CalendarImportService::class) instanceof CalendarImportService);
            assertTrue($locator->get(XmlCalendarParser::class) instanceof XmlCalendarParser);
            assertTrue($locator->get(JsonCalendarParser::class) instanceof JsonCalendarParser);
            assertTrue($locator->get(IcalParser::class) instanceof IcalParser);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Calendar unit: {$name}\n";
    }

    return count($tests);
}
