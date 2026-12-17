<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Beta\Enplus\Booking\Model\CardStockTable;
use Bitrix\Main\Application;
use RuntimeException;

class ReservationService
{
    public function lockBooking(int $bookingId): array
    {
        $result = Application::getConnection()->query(
            'SELECT ID, USER_ID, OWNER_ID, DATE_FROM, DATE_TO, CARD_QTY, STATUS, RESERVED_DATES
             FROM b_enplus_booking
             WHERE ID = ?
             FOR UPDATE',
            [$bookingId]
        );
        $booking = $result->fetch();

        if (!is_array($booking)) {
            throw new RuntimeException("BOOKING_NOT_FOUND: {$bookingId}");
        }

        return $booking;
    }

    public function lockStockRange(string $dateFrom, string $dateTo): array
    {
        $result = Application::getConnection()->query(
            'SELECT ID, STOCK_DATE, TOTAL, RESERVED, AVAILABLE
             FROM b_enplus_card_stock
             WHERE STOCK_DATE BETWEEN ? AND ?
             ORDER BY STOCK_DATE
             FOR UPDATE',
            [$dateFrom, $dateTo]
        );

        $rows = [];
        while ($row = $result->fetch()) {
            $rows[] = $row;
        }

        return $rows;
    }

    public function reserve(array $dates, int $quantity): void
    {
        $this->changeReserved($dates, $quantity);
    }

    public function release(array $dates, int $quantity): void
    {
        $this->changeReserved($dates, -$quantity);
    }

    private function changeReserved(array $dates, int $delta): void
    {
        if ($dates === [] || $delta === 0) {
            throw new \InvalidArgumentException('Dates and a non-zero quantity are required');
        }

        $rows = $this->lockStockRange($dates[0], $dates[count($dates) - 1]);
        $rowsByDate = [];
        foreach ($rows as $row) {
            $rowsByDate[$this->formatDate($row['STOCK_DATE'])] = $row;
        }

        foreach ($dates as $date) {
            if (!isset($rowsByDate[$date])) {
                throw new RuntimeException("STOCK_NOT_FOUND: {$date}");
            }

            $row = $rowsByDate[$date];
            $available = (int)$row['AVAILABLE'];
            $reserved = (int)$row['RESERVED'];
            $newReserved = $reserved + $delta;

            if ($delta > 0 && $available < $delta) {
                throw new \DomainException("INSUFFICIENT_CARDS: {$date}");
            }
            if ($newReserved < 0) {
                throw new RuntimeException("STOCK_RESERVE_MISMATCH: {$date}");
            }

            $result = CardStockTable::update((int)$row['ID'], ['RESERVED' => $newReserved]);
            if (!$result->isSuccess()) {
                throw new RuntimeException(implode('; ', $result->getErrorMessages()));
            }
        }
    }

    private function formatDate(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return (string)$value;
    }
}
