<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Beta\Enplus\Booking\Model\CardStockTable;
use Beta\Enplus\Booking\Model\ClosedDateTable;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use RuntimeException;

class AvailabilityService
{
    public const AVAILABLE = 'available';
    public const INSUFFICIENT = 'insufficient';
    public const CLOSED = 'closed';
    public const BLOCKED = 'blocked';
    public const BLOCKED_V01 = 'blocked_v01';

    private const MODULE_ID = 'enplus.booking';
    private const WEEKDAYS = [
        1 => 'Пн',
        2 => 'Вт',
        3 => 'Ср',
        4 => 'Чт',
        5 => 'Пт',
        6 => 'Сб',
        7 => 'Вс',
    ];

    public function getMatrix(int $qty, string|DateTimeInterface|null $dateFrom = null): array
    {
        date_default_timezone_set('Europe/Moscow');

        $maxQuantity = (int)Option::get(self::MODULE_ID, 'limit_max_cards', 6);
        if ($qty < 1 || $qty > $maxQuantity) {
            throw new InvalidArgumentException('INVALID_QTY');
        }

        $horizon = (int)Option::get(self::MODULE_ID, 'limit_horizon_days', 7);
        if ($horizon < 0) {
            throw new RuntimeException('INVALID_HORIZON_CONFIGURATION');
        }

        $now = $this->now();
        $today = $now->setTime(0, 0);
        $start = $this->normalizeStartDate($dateFrom, $today);
        $end = $start->modify("+{$horizon} days");
        $stocks = $this->loadStocks($start, $end);
        $closedDates = $this->loadClosedDates($start, $end);
        $deadlineHour = (int)Option::get(self::MODULE_ID, 'limit_deadline_hour', 16);
        $matrix = [];
        $current = $start;

        while ($current <= $end) {
            $date = $current->format('Y-m-d');
            $available = $stocks[$date] ?? 0;
            $entry = [
                'date' => $date,
                'available' => $available,
                'weekday' => self::WEEKDAYS[(int)$current->format('N')],
            ];

            if ((int)$current->format('N') >= 6) {
                $entry['available'] = 0;
                $entry['status'] = self::CLOSED;
                $entry['reason'] = 'V02';
            } elseif (isset($closedDates[$date])) {
                $entry['available'] = 0;
                $entry['status'] = self::CLOSED;
                $entry['reason'] = 'V04';
            } elseif ($current == $today && (int)$now->format('H') >= $deadlineHour) {
                $entry['status'] = self::BLOCKED_V01;
                $entry['reason'] = 'V01';
            } elseif ($available < $qty) {
                $entry['status'] = self::INSUFFICIENT;
                $entry['reason'] = 'V03';
            } else {
                $entry['status'] = self::AVAILABLE;
            }

            $matrix[] = $entry;
            $current = $current->modify('+1 day');
        }

        return $matrix;
    }

    public function getReturnDatePreview(string|DateTimeInterface|null $dateFrom = null): string
    {
        date_default_timezone_set('Europe/Moscow');

        $validationService = ServiceLocator::getInstance()->get(ValidationService::class);
        if (!$validationService instanceof ValidationService) {
            throw new RuntimeException('ValidationService is not registered');
        }

        $lastDate = $dateFrom ?? $this->now();

        return $validationService->calcReturnDate($lastDate)->format('Y-m-d');
    }

    protected function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now');
    }

    private function loadStocks(DateTimeImmutable $dateFrom, DateTimeImmutable $dateTo): array
    {
        $rows = CardStockTable::getList([
            'select' => ['STOCK_DATE', 'AVAILABLE'],
            'filter' => [
                '>=STOCK_DATE' => $dateFrom->format('Y-m-d'),
                '<=STOCK_DATE' => $dateTo->format('Y-m-d'),
            ],
            'order' => ['STOCK_DATE' => 'ASC'],
        ])->fetchAll();

        $stocks = [];
        foreach ($rows as $row) {
            $stocks[$this->formatDate($row['STOCK_DATE'])] = (int)$row['AVAILABLE'];
        }

        return $stocks;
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

    private function normalizeStartDate(
        string|DateTimeInterface|null $value,
        DateTimeImmutable $default
    ): DateTimeImmutable {
        if ($value === null || $value === '') {
            return $default;
        }
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)->setTime(0, 0);
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            throw new InvalidArgumentException('INVALID_DATE_FROM');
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
