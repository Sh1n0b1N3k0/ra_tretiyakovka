<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Beta\Enplus\Booking\Import\CalendarParserInterface;
use Beta\Enplus\Booking\Import\IcalParser;
use Beta\Enplus\Booking\Import\JsonCalendarParser;
use Beta\Enplus\Booking\Import\UnsupportedCalendarFormatException;
use Beta\Enplus\Booking\Import\XmlCalendarParser;
use Beta\Enplus\Booking\Model\ClosedDateTable;
use Bitrix\Main\Application;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Type\DateTime;
use RuntimeException;

final class CalendarImportService
{
    public function preview(string $content): array
    {
        date_default_timezone_set('Europe/Moscow');

        $dates = $this->parseDates($content);
        $existingDates = $this->existingDates();
        $newDates = [];
        $alreadyExisting = [];
        foreach ($dates as $date) {
            if (isset($existingDates[$date])) {
                $alreadyExisting[] = $date;
            } else {
                $newDates[] = $date;
            }
        }

        return [
            'dates' => $dates,
            'new_dates' => $newDates,
            'existing_dates' => $alreadyExisting,
            'found' => count($dates),
            'total' => count($dates),
            'new' => count($newDates),
            'existing' => count($alreadyExisting),
            'added' => 0,
            'applied' => false,
        ];
    }

    public function import(string $content, bool $apply = false): array
    {
        date_default_timezone_set('Europe/Moscow');

        $result = $this->preview($content);
        if (!$apply || $result['new_dates'] === []) {
            return $result;
        }

        $connection = Application::getConnection();
        $connection->startTransaction();
        try {
            foreach ($result['new_dates'] as $date) {
                $addResult = ClosedDateTable::add([
                    'CLOSED_DATE' => OrmDate::date($date),
                    'SOURCE' => 'import',
                    'NOTE' => 'Импорт производственного календаря',
                    'CREATED_AT' => new DateTime(),
                ]);
                if (!$addResult->isSuccess()) {
                    throw new RuntimeException(implode('; ', $addResult->getErrorMessages()));
                }
                $result['added']++;
            }
        } catch (\Throwable $exception) {
            $connection->rollbackTransaction();
            throw $exception;
        }
        $connection->commitTransaction();
        $result['applied'] = true;

        return $result;
    }

    private function parseDates(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $trimmed = trim($content);
        if ($trimmed === '') {
            throw new UnsupportedCalendarFormatException();
        }

        $parserClass = match (true) {
            str_starts_with($trimmed, '<') => XmlCalendarParser::class,
            str_starts_with($trimmed, '{'), str_starts_with($trimmed, '[') => JsonCalendarParser::class,
            str_starts_with($trimmed, 'BEGIN:VCALENDAR') => IcalParser::class,
            default => throw new UnsupportedCalendarFormatException(),
        };
        $parser = ServiceLocator::getInstance()->get($parserClass);
        if (!$parser instanceof CalendarParserInterface) {
            throw new RuntimeException('Calendar parser is not registered');
        }

        return $parser->parse($content);
    }

    private function existingDates(): array
    {
        $rows = ClosedDateTable::getList([
            'select' => ['CLOSED_DATE'],
            'order' => ['CLOSED_DATE' => 'ASC'],
        ])->fetchAll();
        $dates = [];
        foreach ($rows as $row) {
            $value = $row['CLOSED_DATE'];
            $date = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string)$value;
            $dates[$date] = true;
        }

        return $dates;
    }
}
