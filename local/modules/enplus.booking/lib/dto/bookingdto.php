<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Dto;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

final class BookingDto
{
    public readonly DateTimeImmutable $dateFrom;
    public readonly DateTimeImmutable $dateTo;

    public function __construct(
        string|DateTimeInterface $dateFrom,
        string|DateTimeInterface $dateTo,
        public readonly int $cardQty,
        public readonly ?int $userId = null,
        public readonly ?int $ownerId = null
    ) {
        $this->dateFrom = self::normalizeDate($dateFrom, 'dateFrom');
        $this->dateTo = self::normalizeDate($dateTo, 'dateTo');

        if ($this->dateFrom > $this->dateTo) {
            throw new InvalidArgumentException('INVALID_DATE_RANGE');
        }
    }

    private static function normalizeDate(
        string|DateTimeInterface $value,
        string $field
    ): DateTimeImmutable {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone('Europe/Moscow'))
                ->setTime(0, 0);
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value,
            new DateTimeZone('Europe/Moscow')
        );
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            $code = $field === 'dateFrom' ? 'INVALID_DATE_FROM' : 'INVALID_DATE_TO';
            throw new InvalidArgumentException($code);
        }

        return $date;
    }
}
