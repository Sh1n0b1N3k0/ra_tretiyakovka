<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Bitrix\Main\Type\Date;
use Bitrix\Main\Type\DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

final class OrmDate
{
    public static function date(mixed $value): Date
    {
        date_default_timezone_set('Europe/Moscow');

        if ($value instanceof DateTime) {
            return new Date($value->format('Y-m-d'), 'Y-m-d');
        }
        if ($value instanceof Date) {
            return $value;
        }
        if ($value instanceof DateTimeInterface) {
            return new Date($value->format('Y-m-d'), 'Y-m-d');
        }

        return new Date(self::ymd($value), 'Y-m-d');
    }

    public static function dateTime(mixed $value): DateTime
    {
        date_default_timezone_set('Europe/Moscow');
        $timezone = new DateTimeZone('Europe/Moscow');

        if ($value instanceof DateTime) {
            return $value;
        }
        if ($value instanceof Date || $value instanceof DateTimeInterface) {
            return new DateTime($value->format('Y-m-d H:i:s'), 'Y-m-d H:i:s', $timezone);
        }

        $string = trim((string)$value);
        $format = str_contains($string, ':') ? 'Y-m-d H:i:s' : 'Y-m-d';

        return new DateTime($string, $format, $timezone);
    }

    public static function ymd(mixed $value): string
    {
        if ($value instanceof Date || $value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (is_object($value) && method_exists($value, 'format')) {
            return (string)$value->format('Y-m-d');
        }

        return (string)$value;
    }

    public static function dateTimeAtom(mixed $value): string
    {
        date_default_timezone_set('Europe/Moscow');
        $timezone = new DateTimeZone('Europe/Moscow');

        if (is_object($value) && method_exists($value, 'format')) {
            $string = (string)$value->format('Y-m-d H:i:s');
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $string, $timezone);
        } else {
            $date = new DateTimeImmutable((string)$value, $timezone);
        }

        if ($date === false) {
            throw new InvalidArgumentException('Invalid datetime value');
        }

        return $date->setTimezone($timezone)->format(DATE_ATOM);
    }
}
