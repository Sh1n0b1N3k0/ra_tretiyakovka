<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Beta\Enplus\Booking\Dto\BookingDto;
use Beta\Enplus\Booking\Dto\ValidationResult;
use Beta\Enplus\Booking\Model\CardStockTable;
use Beta\Enplus\Booking\Model\ClosedDateTable;
use Bitrix\Main\Config\Option;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

class ValidationService
{
    private const MODULE_ID = 'enplus.booking';

    public function validate(BookingDto $dto): ValidationResult
    {
        date_default_timezone_set('Europe/Moscow');

        $now = $this->now();
        $today = $now->setTime(0, 0);
        $maxQuantity = (int)Option::get(self::MODULE_ID, 'limit_max_cards', 6);
        $horizon = (int)Option::get(self::MODULE_ID, 'limit_horizon_days', 7);
        $deadlineHour = (int)Option::get(self::MODULE_ID, 'limit_deadline_hour', 16);
        if ($horizon < 0 || $deadlineHour < 0 || $deadlineHour > 23) {
            throw new RuntimeException('INVALID_VALIDATION_CONFIGURATION');
        }

        $errors = [];
        if ($dto->cardQty < 1 || $dto->cardQty > $maxQuantity) {
            $errors[] = [
                'code' => 'INVALID_QTY',
                'message' => "Количество карт: 1–{$maxQuantity}",
            ];
        }

        $maxDate = $today->modify("+{$horizon} days");
        if ($dto->dateTo > $maxDate) {
            $errors[] = [
                'code' => 'DATE_OUT_OF_HORIZON',
                'message' => "Дата окончания бронирования превышает T+{$horizon}",
                'max_date' => $maxDate->format('Y-m-d'),
            ];
        }

        if ($dto->dateFrom == $today) {
            $deadline = $today->setTime($deadlineHour, 0, 0);
            if ($now >= $deadline) {
                $errors[] = [
                    'code' => 'VALIDATION_V01',
                    'message' => "Бронирование на текущий день доступно до {$deadlineHour}:00 мск",
                ];
            }
        }

        $weekendBoundaries = [];
        foreach ([$dto->dateFrom, $dto->dateTo] as $boundary) {
            if ((int)$boundary->format('N') >= 6) {
                $weekendBoundaries[] = $boundary->format('Y-m-d');
            }
        }
        if ($weekendBoundaries !== []) {
            $errors[] = [
                'code' => 'VALIDATION_V02',
                'message' => 'Первый или последний день диапазона — выходной',
                'dates' => array_values(array_unique($weekendBoundaries)),
            ];
        }

        if ($dto->cardQty >= 1 && $dto->cardQty <= $maxQuantity) {
            $shortages = $this->findShortages($dto);
            if ($shortages !== []) {
                $errors[] = [
                    'code' => 'VALIDATION_V03',
                    'message' => 'В один из забронированных дней недостаточно карт в наличии',
                    'dates' => array_column($shortages, 'date'),
                    'shortages' => $shortages,
                ];
            }
        }

        $closedDates = $this->loadClosedDates($dto->dateFrom, $dto->dateTo);
        $warnings = [];
        if ($closedDates !== []) {
            $warnings[] = [
                'code' => 'V04_CLOSED_DATE_IN_RANGE',
                'message' => 'Обратите внимание! В диапазоне есть закрытые даты Третьяковской галереи',
                'dates' => array_keys($closedDates),
            ];
        }

        return new ValidationResult($errors, $warnings, $this->calcReturnDate($dto->dateTo));
    }

    public function calcReturnDate(string|DateTimeInterface $dateTo): DateTimeImmutable
    {
        date_default_timezone_set('Europe/Moscow');

        $lastDate = $this->normalizeDate($dateTo);
        $candidate = $lastDate->modify('+1 day');
        $closedDates = $this->loadClosedDates($candidate);

        while ((int)$candidate->format('N') >= 6 || isset($closedDates[$candidate->format('Y-m-d')])) {
            $candidate = $candidate->modify('+1 day');
        }

        return $candidate;
    }

    protected function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now');
    }

    private function findShortages(BookingDto $dto): array
    {
        $rows = CardStockTable::getList([
            'select' => ['STOCK_DATE', 'AVAILABLE'],
            'filter' => [
                '>=STOCK_DATE' => $dto->dateFrom->format('Y-m-d'),
                '<=STOCK_DATE' => $dto->dateTo->format('Y-m-d'),
            ],
            'order' => ['STOCK_DATE' => 'ASC'],
        ])->fetchAll();

        $stocks = [];
        foreach ($rows as $row) {
            $stocks[$this->formatDate($row['STOCK_DATE'])] = (int)$row['AVAILABLE'];
        }

        $shortages = [];
        $current = $dto->dateFrom;
        while ($current <= $dto->dateTo) {
            $date = $current->format('Y-m-d');
            $available = $stocks[$date] ?? 0;
            if ($available < $dto->cardQty) {
                $shortages[] = [
                    'date' => $date,
                    'available' => $available,
                    'requested' => $dto->cardQty,
                ];
            }
            $current = $current->modify('+1 day');
        }

        return $shortages;
    }

    private function loadClosedDates(
        DateTimeImmutable $dateFrom,
        ?DateTimeImmutable $dateTo = null
    ): array {
        $filter = ['>=CLOSED_DATE' => $dateFrom->format('Y-m-d')];
        if ($dateTo !== null) {
            $filter['<=CLOSED_DATE'] = $dateTo->format('Y-m-d');
        }

        $rows = ClosedDateTable::getList([
            'select' => ['CLOSED_DATE'],
            'filter' => $filter,
            'order' => ['CLOSED_DATE' => 'ASC'],
        ])->fetchAll();

        $dates = [];
        foreach ($rows as $row) {
            $dates[$this->formatDate($row['CLOSED_DATE'])] = true;
        }

        return $dates;
    }

    private function normalizeDate(string|DateTimeInterface $value): DateTimeImmutable
    {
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
            throw new InvalidArgumentException('INVALID_DATE_TO');
        }

        return $date;
    }

    private function formatDate(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return (string)$value;
    }
}
