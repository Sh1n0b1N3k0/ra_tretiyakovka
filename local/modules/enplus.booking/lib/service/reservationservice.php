<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Beta\Enplus\Booking\Exception\InsufficientCardsException;
use Beta\Enplus\Booking\Model\CardStockTable;
use Bitrix\Main\Application;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

class ReservationService
{
    private bool $transactionActive = false;

    public function reserve(int $bookingId, array $dates, int $quantity): void
    {
        date_default_timezone_set('Europe/Moscow');

        $dates = $this->normalizeDates($dates);
        $this->assertQuantity($quantity);
        $this->runInTransaction(function () use ($bookingId, $dates, $quantity): void {
            $this->reserveInActiveTransaction($bookingId, $dates, $quantity);
        });
    }

    public function reserveInActiveTransaction(int $bookingId, array $dates, int $quantity): void
    {
        date_default_timezone_set('Europe/Moscow');

        $dates = $this->normalizeDates($dates);
        $this->assertQuantity($quantity);
        $booking = $this->lockBooking($bookingId);
        $this->assertBookingMatches($booking, $dates, $quantity);
        $rows = $this->lockStockDates($dates);
        $this->reserveLockedRows($rows, $dates, $quantity);
    }

    public function release(array $dates, int $quantity): void
    {
        date_default_timezone_set('Europe/Moscow');

        $dates = $this->normalizeDates($dates);
        $this->assertQuantity($quantity);
        $rows = $this->lockStockRange($dates[0], $dates[count($dates) - 1]);
        $rowsByDate = [];
        foreach ($rows as $row) {
            $rowsByDate[$this->formatDate($row['STOCK_DATE'])] = $row;
        }

        $updates = [];
        foreach ($dates as $date) {
            if (!isset($rowsByDate[$date])) {
                throw new RuntimeException("STOCK_NOT_FOUND: {$date}");
            }

            $row = $rowsByDate[$date];
            $total = (int)$row['TOTAL'];
            $reserved = (int)$row['RESERVED'];
            $available = (int)$row['AVAILABLE'];
            if ($available !== $total - $reserved) {
                throw new RuntimeException("STOCK_INVARIANT_VIOLATION: {$date}");
            }

            $newReserved = $reserved - $quantity;
            if ($newReserved < 0) {
                throw new RuntimeException("STOCK_RESERVE_MISMATCH: {$date}");
            }
            $updates[] = [
                'id' => (int)$row['ID'],
                'date' => $date,
                'reserved' => $newReserved,
                'available' => $total - $newReserved,
            ];
        }

        foreach ($updates as $update) {
            $result = CardStockTable::update($update['id'], [
                'RESERVED' => $update['reserved'],
                'AVAILABLE' => $update['available'],
            ]);
            if (!$result->isSuccess()) {
                throw new RuntimeException(implode('; ', $result->getErrorMessages()));
            }

            $stored = CardStockTable::getById($update['id'])->fetch();
            if (!is_array($stored)) {
                throw new RuntimeException("STOCK_NOT_FOUND_AFTER_UPDATE: {$update['id']}");
            }

            if ((int)$stored['RESERVED'] !== $update['reserved']
                || (int)$stored['AVAILABLE'] !== $update['available']
                || (int)$stored['AVAILABLE'] !== (int)$stored['TOTAL'] - (int)$stored['RESERVED']
            ) {
                throw new RuntimeException("STOCK_INVARIANT_VIOLATION_AFTER_UPDATE: {$update['date']}");
            }
        }
    }

    public function replaceInActiveTransaction(
        array $oldDates,
        int $oldQuantity,
        array $newDates,
        int $newQuantity,
        callable $validate
    ): mixed {
        date_default_timezone_set('Europe/Moscow');

        $oldDates = $this->normalizeDates($oldDates);
        $newDates = $this->normalizeDates($newDates);
        $this->assertQuantity($oldQuantity);
        $this->assertQuantity($newQuantity);

        $allDates = array_values(array_unique(array_merge($oldDates, $newDates)));
        sort($allDates);
        $this->lockStockDates($allDates);

        $this->release($oldDates, $oldQuantity);
        $validation = $validate();

        $rows = $this->lockStockDates($newDates);
        $this->reserveLockedRows($rows, $newDates, $newQuantity);

        return $validation;
    }

    public function lockBooking(int $bookingId): array
    {
        $id = (int)$bookingId;
        $result = Application::getConnection()->query(
            "SELECT ID, USER_ID, OWNER_ID, DATE_FROM, DATE_TO, RETURN_DATE, CARD_QTY, STATUS, RESERVED_DATES
             FROM b_enplus_booking
             WHERE ID = {$id}
             FOR UPDATE"
        );
        $booking = $result->fetch();

        if (!is_array($booking)) {
            throw new RuntimeException("BOOKING_NOT_FOUND: {$bookingId}");
        }

        return $booking;
    }

    public function lockNotificationBooking(int $bookingId): array
    {
        $id = (int)$bookingId;
        $result = Application::getConnection()->query(
            "SELECT ID, USER_ID, OWNER_ID, DATE_FROM, DATE_TO, RETURN_DATE, CARD_QTY, STATUS,
                    IS_OVERDUE, NOTIF_T01_DATE, NOTIF_T02_DATE, NOTIF_T03_DATE, NOTIF_T03_SCHEDULED_DATE
             FROM b_enplus_booking
             WHERE ID = {$id}
             FOR UPDATE"
        );
        $booking = $result->fetch();
        if (!is_array($booking)) {
            throw new RuntimeException("BOOKING_NOT_FOUND: {$bookingId}");
        }

        return $booking;
    }

    public function lockStockRange(string $dateFrom, string $dateTo): array
    {
        $helper = Application::getConnection()->getSqlHelper();
        $fromLiteral = $helper->convertToDbDate(OrmDate::date($dateFrom));
        $toLiteral = $helper->convertToDbDate(OrmDate::date($dateTo));

        $result = Application::getConnection()->query(
            "SELECT ID, STOCK_DATE, TOTAL, RESERVED, AVAILABLE
             FROM b_enplus_card_stock
             WHERE STOCK_DATE BETWEEN {$fromLiteral} AND {$toLiteral}
             ORDER BY STOCK_DATE
             FOR UPDATE"
        );

        $rows = [];
        while ($row = $result->fetch()) {
            $rows[] = $row;
        }

        return $rows;
    }

    private function lockStockDates(array $dates): array
    {
        sort($dates);
        $helper = Application::getConnection()->getSqlHelper();
        $literals = array_map(
            static fn($date): string => $helper->convertToDbDate(OrmDate::date($date)),
            $dates
        );
        $inList = implode(', ', $literals);
        $result = Application::getConnection()->query(
            "SELECT ID, STOCK_DATE, TOTAL, RESERVED, AVAILABLE
             FROM b_enplus_card_stock
             WHERE STOCK_DATE IN ({$inList})
             ORDER BY STOCK_DATE
             FOR UPDATE"
        );

        $rows = [];
        while ($row = $result->fetch()) {
            $rows[] = $row;
        }

        return $rows;
    }

    private function reserveLockedRows(array $rows, array $dates, int $quantity): void
    {
        $rowsByDate = [];
        foreach ($rows as $row) {
            $rowsByDate[$this->formatDate($row['STOCK_DATE'])] = $row;
        }

        $updates = [];
        foreach ($dates as $date) {
            if (!isset($rowsByDate[$date])) {
                throw new RuntimeException("STOCK_NOT_FOUND: {$date}");
            }

            $row = $rowsByDate[$date];
            $total = (int)$row['TOTAL'];
            $reserved = (int)$row['RESERVED'];
            $available = (int)$row['AVAILABLE'];
            if ($available !== $total - $reserved) {
                throw new RuntimeException("STOCK_INVARIANT_VIOLATION: {$date}");
            }
            if ($available < $quantity) {
                throw new InsufficientCardsException($date, $available, $quantity);
            }

            $updates[] = [
                'id' => (int)$row['ID'],
                'date' => $date,
                'available' => $available - $quantity,
                'reserved' => $reserved + $quantity,
            ];
        }

        foreach ($updates as $update) {
            $result = CardStockTable::update($update['id'], [
                'AVAILABLE' => $update['available'],
                'RESERVED' => $update['reserved'],
            ]);
            if (!$result->isSuccess()) {
                throw new RuntimeException(implode('; ', $result->getErrorMessages()));
            }

            $stored = CardStockTable::getById($update['id'])->fetch();
            if (!is_array($stored)) {
                throw new RuntimeException("STOCK_NOT_FOUND_AFTER_UPDATE: {$update['id']}");
            }

            if ((int)$stored['AVAILABLE'] !== $update['available']
                || (int)$stored['RESERVED'] !== $update['reserved']
                || (int)$stored['AVAILABLE'] !== (int)$stored['TOTAL'] - (int)$stored['RESERVED']
            ) {
                throw new RuntimeException("STOCK_INVARIANT_VIOLATION_AFTER_UPDATE: {$update['date']}");
            }
        }
    }

    private function runInTransaction(callable $operation): void
    {
        if ($this->transactionActive) {
            $operation();

            return;
        }

        $connection = Application::getConnection();
        $connection->startTransaction();
        $this->transactionActive = true;

        try {
            $operation();
        } catch (\Throwable $exception) {
            try {
                $connection->rollbackTransaction();
            } finally {
                $this->transactionActive = false;
            }

            throw $exception;
        }

        $this->transactionActive = false;
        $connection->commitTransaction();
    }

    private function assertBookingMatches(array $booking, array $dates, int $quantity): void
    {
        if ((int)$booking['CARD_QTY'] !== $quantity
            || $this->formatDate($booking['DATE_FROM']) !== $dates[0]
            || $this->formatDate($booking['DATE_TO']) !== $dates[count($dates) - 1]
        ) {
            throw new InvalidArgumentException('RESERVATION_BOOKING_MISMATCH');
        }

        $reservedDates = json_decode((string)$booking['RESERVED_DATES'], true, 512, JSON_THROW_ON_ERROR);
        if ($reservedDates !== $dates) {
            throw new InvalidArgumentException('RESERVATION_BOOKING_MISMATCH');
        }
    }

    private function normalizeDates(array $dates): array
    {
        if ($dates === []) {
            throw new InvalidArgumentException('RESERVATION_DATES_REQUIRED');
        }

        $normalized = [];
        foreach ($dates as $date) {
            if (!is_string($date)) {
                throw new InvalidArgumentException('INVALID_RESERVATION_DATE');
            }
            $parsed = DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $date,
                new DateTimeZone('Europe/Moscow')
            );
            $errors = DateTimeImmutable::getLastErrors();
            if ($parsed === false
                || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
                || $parsed->format('Y-m-d') !== $date
            ) {
                throw new InvalidArgumentException('INVALID_RESERVATION_DATE');
            }
            $normalized[] = $date;
        }

        $normalized = array_values(array_unique($normalized));
        sort($normalized);
        if (count($normalized) !== count($dates)) {
            throw new InvalidArgumentException('DUPLICATE_RESERVATION_DATES');
        }
        for ($index = 1; $index < count($normalized); $index++) {
            $expected = (new DateTimeImmutable($normalized[$index - 1]))->modify('+1 day')->format('Y-m-d');
            if ($normalized[$index] !== $expected) {
                throw new InvalidArgumentException('NON_CONTIGUOUS_RESERVATION_DATES');
            }
        }

        return $normalized;
    }

    private function assertQuantity(int $quantity): void
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('INVALID_RESERVATION_QUANTITY');
        }
    }

    private function formatDate(mixed $value): string
    {
        return OrmDate::ymd($value);
    }
}
