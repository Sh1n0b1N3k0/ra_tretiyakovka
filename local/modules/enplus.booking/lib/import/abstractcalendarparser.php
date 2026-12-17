<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Import;

use DateTimeImmutable;
use DateTimeZone;

abstract class AbstractCalendarParser implements CalendarParserInterface
{
    protected function normalizeDates(array $dates): array
    {
        $normalized = [];
        foreach ($dates as $date) {
            if (!is_string($date)) {
                throw new UnsupportedCalendarFormatException();
            }
            $parsed = DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                trim($date),
                new DateTimeZone('Europe/Moscow')
            );
            $errors = DateTimeImmutable::getLastErrors();
            if ($parsed === false
                || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
                || $parsed->format('Y-m-d') !== trim($date)
            ) {
                throw new UnsupportedCalendarFormatException();
            }
            $normalized[$parsed->format('Y-m-d')] = true;
        }

        if ($normalized === []) {
            throw new UnsupportedCalendarFormatException();
        }

        $result = array_keys($normalized);
        sort($result);

        return $result;
    }

    protected function isNonWorkingType(mixed $type): bool
    {
        if (is_bool($type)) {
            return $type;
        }
        if (is_int($type) || is_float($type)) {
            return (int)$type === 1;
        }
        if (!is_string($type)) {
            throw new UnsupportedCalendarFormatException();
        }

        $normalized = mb_strtolower(trim($type));
        if (in_array($normalized, [
            '1',
            'nonworking',
            'non-working',
            'non_working',
            'holiday',
            'weekend',
            'day_off',
            'нерабочий',
            'выходной',
        ], true)) {
            return true;
        }
        if (in_array($normalized, [
            '0',
            '2',
            '3',
            'working',
            'workday',
            'рабочий',
        ], true)) {
            return false;
        }

        throw new UnsupportedCalendarFormatException();
    }
}
