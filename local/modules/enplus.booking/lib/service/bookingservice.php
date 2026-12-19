<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Beta\Enplus\Booking\Agent\BookingAgent;
use Beta\Enplus\Booking\Dto\BookingDto;
use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Exception\BookingValidationException;
use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Model\CardStockTable;
use Bitrix\Main\Application;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Diag\Debug;
use Bitrix\Main\Type\DateTime;
use RuntimeException;

class BookingService
{
    private bool $transactionActive = false;

    public function createBooking(BookingDto $dto): array
    {
        date_default_timezone_set('Europe/Moscow');

        $userId = (int)($dto->userId ?? 0);
        $ownerId = (int)($dto->ownerId ?? $userId);
        if ($userId < 1 || $ownerId < 1) {
            throw new \InvalidArgumentException('VALID_USER_AND_OWNER_REQUIRED');
        }

        $validation = $this->validationService()->validate($dto);
        if (!$validation->isValid()) {
            throw new BookingValidationException($validation);
        }

        $dateFrom = $dto->dateFrom->format('Y-m-d');
        $dateTo = $dto->dateTo->format('Y-m-d');
        $returnDate = $validation->returnDate->format('Y-m-d');
        $dates = $this->createDateRange($dateFrom, $dateTo);
        $quantity = $dto->cardQty;

        $result = $this->runInTransaction(function () use (
            $userId,
            $ownerId,
            $dateFrom,
            $dateTo,
            $returnDate,
            $dates,
            $quantity,
            $validation
        ): array {
            $activeCount = BookingTable::getCount([
                '=OWNER_ID' => $ownerId,
                '=STATUS' => [BookingStatus::New->value, BookingStatus::Issued->value],
            ]);
            if ($activeCount > 0) {
                throw new \DomainException('BOOKING_LIMIT_EXCEEDED');
            }

            $addResult = BookingTable::add([
                'USER_ID' => $userId,
                'OWNER_ID' => $ownerId,
                'DATE_FROM' => OrmDate::date($dateFrom),
                'DATE_TO' => OrmDate::date($dateTo),
                'RETURN_DATE' => OrmDate::date($returnDate),
                'CARD_QTY' => $quantity,
                'STATUS' => BookingStatus::New->value,
                'RESERVED_DATES' => json_encode($dates, JSON_THROW_ON_ERROR),
            ]);
            if (!$addResult->isSuccess()) {
                throw new RuntimeException(implode('; ', $addResult->getErrorMessages()));
            }

            $bookingId = (int)$addResult->getId();
            $this->reservationService()->reserveInActiveTransaction($bookingId, $dates, $quantity);
            $this->recalcStock($dateFrom, $dateTo);
            $this->logBookingEvent('create', $bookingId, $userId, null);

            return [
                'bookingId' => $bookingId,
                'status' => BookingStatus::New->value,
                'returnDate' => $returnDate,
                'reservedDates' => $dates,
                'ownerId' => $ownerId,
                'initiatorId' => $userId,
                'warnings' => $validation->warnings,
            ];
        });

        BookingAgent::schedule($result['bookingId']);

        return $result;
    }

    public function create(array $data): int
    {
        date_default_timezone_set('Europe/Moscow');

        $dateFrom = $this->normalizeDate($data['DATE_FROM'] ?? null, 'DATE_FROM');
        $dateTo = $this->normalizeDate($data['DATE_TO'] ?? null, 'DATE_TO');
        $returnDate = $this->normalizeDate($data['RETURN_DATE'] ?? null, 'RETURN_DATE');
        $quantity = (int)($data['CARD_QTY'] ?? 1);
        $userId = (int)($data['USER_ID'] ?? 0);
        $ownerId = (int)($data['OWNER_ID'] ?? $userId);

        if ($dateFrom > $dateTo) {
            throw new \InvalidArgumentException('DATE_FROM must not be later than DATE_TO');
        }
        if ($quantity < 1 || $userId < 1 || $ownerId < 1) {
            throw new \InvalidArgumentException('Valid USER_ID, OWNER_ID and CARD_QTY are required');
        }

        $dates = $this->createDateRange($dateFrom, $dateTo);

        return $this->runInTransaction(function () use (
            $dateFrom,
            $dateTo,
            $returnDate,
            $quantity,
            $userId,
            $ownerId,
            $dates
        ): int {
            $result = BookingTable::add([
                'USER_ID' => $userId,
                'OWNER_ID' => $ownerId,
                'DATE_FROM' => OrmDate::date($dateFrom),
                'DATE_TO' => OrmDate::date($dateTo),
                'RETURN_DATE' => OrmDate::date($returnDate),
                'CARD_QTY' => $quantity,
                'STATUS' => BookingStatus::New->value,
                'RESERVED_DATES' => json_encode($dates, JSON_THROW_ON_ERROR),
            ]);
            if (!$result->isSuccess()) {
                throw new RuntimeException(implode('; ', $result->getErrorMessages()));
            }

            $bookingId = (int)$result->getId();
            $this->reservationService()->reserveInActiveTransaction($bookingId, $dates, $quantity);
            $this->recalcStock($dateFrom, $dateTo);
            $this->logBookingEvent('create', $bookingId, $userId, null);

            return $bookingId;
        });
    }

    public function getMyList(int $userId): array
    {
        date_default_timezone_set('Europe/Moscow');

        $rows = BookingTable::getList([
            'filter' => [
                '=OWNER_ID' => $userId,
                '=STATUS' => [BookingStatus::New->value, BookingStatus::Issued->value],
            ],
            'order' => ['DATE_FROM' => 'ASC', 'ID' => 'ASC'],
        ])->fetchAll();

        $items = array_map(static function (array $row): array {
            $status = BookingStatus::from((string)$row['STATUS']);
            $createdAt = !empty($row['CREATED_AT']) ? OrmDate::dateTimeAtom($row['CREATED_AT']) : null;

            return [
                'id' => (int)$row['ID'],
                'status' => $status->value,
                'status_title' => $status === BookingStatus::New ? 'Новая' : 'Выдано',
                'date_from' => OrmDate::ymd($row['DATE_FROM']),
                'date_to' => OrmDate::ymd($row['DATE_TO']),
                'return_date' => OrmDate::ymd($row['RETURN_DATE']),
                'card_qty' => (int)$row['CARD_QTY'],
                'can_cancel' => $status === BookingStatus::New,
                'is_overdue' => ($row['IS_OVERDUE'] ?? 'N') === 'Y',
                'created_at' => $createdAt,
                'initiator_id' => (int)$row['USER_ID'],
                'owner_id' => (int)$row['OWNER_ID'],
            ];
        }, $rows);

        return [
            'items' => $items,
            'server_time' => (new \DateTimeImmutable('now'))->format(DATE_ATOM),
        ];
    }

    public function update(int $bookingId, BookingDto $dto, ?int $actorId = null): array
    {
        date_default_timezone_set('Europe/Moscow');

        $actorId ??= (int)$dto->userId;

        return $this->runInTransaction(function () use ($bookingId, $dto, $actorId): array {
            $booking = $this->reservationService()->lockBooking($bookingId);
            $this->assertStatus($booking, BookingStatus::New);

            $oldDates = $this->decodeReservedDates($booking['RESERVED_DATES']);
            $newDates = $this->createDateRange(
                $dto->dateFrom->format('Y-m-d'),
                $dto->dateTo->format('Y-m-d')
            );
            $old = [
                'dateFrom' => $this->normalizeDate($booking['DATE_FROM'], 'DATE_FROM'),
                'dateTo' => $this->normalizeDate($booking['DATE_TO'], 'DATE_TO'),
                'cardQty' => (int)$booking['CARD_QTY'],
                'returnDate' => $this->normalizeDate($booking['RETURN_DATE'], 'RETURN_DATE'),
            ];

            $validation = $this->reservationService()->replaceInActiveTransaction(
                $oldDates,
                (int)$booking['CARD_QTY'],
                $newDates,
                $dto->cardQty,
                function () use ($dto) {
                    $result = $this->validationService()->validate($dto);
                    if (!$result->isValid()) {
                        throw new BookingValidationException($result);
                    }

                    return $result;
                }
            );

            $returnDate = $validation->returnDate->format('Y-m-d');
            $this->updateBooking($bookingId, [
                'DATE_FROM' => $newDates[0],
                'DATE_TO' => $newDates[count($newDates) - 1],
                'RETURN_DATE' => $returnDate,
                'CARD_QTY' => $dto->cardQty,
                'RESERVED_DATES' => json_encode($newDates, JSON_THROW_ON_ERROR),
            ]);

            $allDates = array_merge($oldDates, $newDates);
            $this->recalcStock(min($allDates), max($allDates));
            $this->logBookingEvent('update', $bookingId, $actorId, $booking);

            return [
                'bookingId' => $bookingId,
                'status' => BookingStatus::New->value,
                'dateFrom' => $newDates[0],
                'dateTo' => $newDates[count($newDates) - 1],
                'cardQty' => $dto->cardQty,
                'returnDate' => $returnDate,
                'reservedDates' => $newDates,
                'old' => $old,
                'warnings' => $validation->warnings,
            ];
        });
    }

    public function cancel(int $bookingId, ?int $actorId = null): void
    {
        date_default_timezone_set('Europe/Moscow');

        $this->runInTransaction(function () use ($bookingId, $actorId): void {
            $booking = $this->reservationService()->lockBooking($bookingId);
            $this->assertStatus($booking, BookingStatus::New);
            $dates = $this->decodeReservedDates($booking['RESERVED_DATES']);

            $this->reservationService()->release($dates, (int)$booking['CARD_QTY']);
            $this->updateBooking($bookingId, ['STATUS' => BookingStatus::Cancelled->value]);
            $this->recalcStock($dates[0], $dates[count($dates) - 1]);
            $this->logBookingEvent('cancel', $bookingId, $actorId ?? 0, $booking);
        });
        BookingAgent::remove($bookingId);
    }

    public function issue(int $bookingId, ?int $actorId = null): void
    {
        date_default_timezone_set('Europe/Moscow');

        $this->runInTransaction(function () use ($bookingId, $actorId): void {
            $booking = $this->reservationService()->lockBooking($bookingId);
            $this->assertStatus($booking, BookingStatus::New);

            $this->updateBooking($bookingId, [
                'STATUS' => BookingStatus::Issued->value,
                'ISSUED_AT' => new DateTime(),
            ]);
            $this->recalcStock($booking['DATE_FROM'], $booking['DATE_TO']);
            $this->logBookingEvent('issue', $bookingId, $actorId ?? 0, $booking);
        });
        BookingAgent::remove($bookingId);
    }

    public function unissue(int $bookingId, ?int $actorId = null): void
    {
        date_default_timezone_set('Europe/Moscow');

        $this->runInTransaction(function () use ($bookingId, $actorId): void {
            $booking = $this->reservationService()->lockBooking($bookingId);
            $this->assertStatus($booking, BookingStatus::Issued);

            $this->updateBooking($bookingId, [
                'STATUS' => BookingStatus::New->value,
                'ISSUED_AT' => null,
            ]);
            $this->logBookingEvent('unissue', $bookingId, $actorId ?? 0, $booking);
        });
    }

    public function close(int $bookingId, ?int $actorId = null): void
    {
        date_default_timezone_set('Europe/Moscow');

        $this->runInTransaction(function () use ($bookingId, $actorId): void {
            $booking = $this->reservationService()->lockBooking($bookingId);
            $this->assertStatus($booking, BookingStatus::Issued);
            $dates = $this->decodeReservedDates($booking['RESERVED_DATES']);

            $this->reservationService()->release($dates, (int)$booking['CARD_QTY']);
            $this->updateBooking($bookingId, [
                'STATUS' => BookingStatus::Closed->value,
                'RETURNED_AT' => new DateTime(),
            ]);
            $this->recalcStock($dates[0], $dates[count($dates) - 1]);
            $this->logBookingEvent('close', $bookingId, $actorId ?? 0, $booking);
        });
    }

    public function unclose(int $bookingId, ?int $actorId = null): void
    {
        date_default_timezone_set('Europe/Moscow');

        $this->runInTransaction(function () use ($bookingId, $actorId): void {
            $booking = $this->reservationService()->lockBooking($bookingId);
            if (BookingStatus::from((string)$booking['STATUS']) === BookingStatus::Cancelled) {
                throw new \DomainException('OPERATION_NOT_ALLOWED');
            }
            $this->assertStatus($booking, BookingStatus::Closed);
            $dates = $this->decodeReservedDates($booking['RESERVED_DATES']);
            $quantity = (int)$booking['CARD_QTY'];

            $this->reservationService()->reserveInActiveTransaction($bookingId, $dates, $quantity);
            $this->updateBooking($bookingId, [
                'STATUS' => BookingStatus::Issued->value,
                'RETURNED_AT' => null,
            ]);
            $this->recalcStock($dates[0], $dates[count($dates) - 1]);
            $this->logBookingEvent('unclose', $bookingId, $actorId ?? 0, $booking);
        });
    }

    public function archive(int $bookingId, ?int $actorId = null): void
    {
        date_default_timezone_set('Europe/Moscow');

        $archivedBooking = null;
        $this->runInTransaction(function () use ($bookingId, $actorId, &$archivedBooking): void {
            $booking = $this->reservationService()->lockBooking($bookingId);
            $this->assertStatus($booking, BookingStatus::New);
            $dates = $this->decodeReservedDates($booking['RESERVED_DATES']);

            $this->reservationService()->release($dates, (int)$booking['CARD_QTY']);
            $this->updateBooking($bookingId, ['STATUS' => BookingStatus::Archived->value]);
            $this->recalcStock($dates[0], $dates[count($dates) - 1]);
            $this->logBookingEvent('archive', $bookingId, $actorId ?? 0, $booking);
            $archivedBooking = $booking;
        });
        BookingAgent::remove($bookingId);
        $this->onArchived($bookingId, $archivedBooking);
    }

    protected function onArchived(int $bookingId, array $booking): void
    {
    }

    public function restore(int $bookingId, ?int $actorId = null): void
    {
        date_default_timezone_set('Europe/Moscow');

        $restoredBooking = null;
        $this->runInTransaction(function () use ($bookingId, $actorId, &$restoredBooking): void {
            $booking = $this->reservationService()->lockBooking($bookingId);
            $this->assertStatus($booking, BookingStatus::Archived);
            $this->updateBooking($bookingId, ['STATUS' => BookingStatus::New->value]);
            $this->logBookingEvent('restore', $bookingId, $actorId ?? 0, $booking);
            $restoredBooking = $booking;
        });
        $this->onRestored($bookingId, $restoredBooking);
    }

    protected function onRestored(int $bookingId, array $booking): void
    {
    }

    public function recalcStock(mixed $dateFrom, mixed $dateTo): void
    {
        date_default_timezone_set('Europe/Moscow');

        $dateFrom = $this->normalizeDate($dateFrom, 'DATE_FROM');
        $dateTo = $this->normalizeDate($dateTo, 'DATE_TO');
        if ($dateFrom > $dateTo) {
            throw new \InvalidArgumentException('DATE_FROM must not be later than DATE_TO');
        }

        $this->runInTransaction(function () use ($dateFrom, $dateTo): void {
            $rows = $this->reservationService()->lockStockRange($dateFrom, $dateTo);

            foreach ($rows as $row) {
                $id = (int)$row['ID'];
                $total = (int)$row['TOTAL'];
                $reserved = (int)$row['RESERVED'];
                $available = $total - $reserved;

                if ($available < 0) {
                    throw new \DomainException("NEGATIVE_AVAILABLE: {$row['STOCK_DATE']}");
                }

                $result = CardStockTable::update($id, ['AVAILABLE' => $available]);
                if (!$result->isSuccess()) {
                    throw new RuntimeException(implode('; ', $result->getErrorMessages()));
                }

                $stored = CardStockTable::getById($id)->fetch();
                if (!is_array($stored)) {
                    throw new RuntimeException("STOCK_NOT_FOUND_AFTER_UPDATE: {$id}");
                }

                $storedAvailable = (int)$stored['AVAILABLE'];
                if ($storedAvailable < 0
                    || $storedAvailable !== $available
                    || $storedAvailable !== (int)$stored['TOTAL'] - (int)$stored['RESERVED']
                ) {
                    throw new RuntimeException("STOCK_INVARIANT_VIOLATION: {$id}");
                }

                Debug::writeToFile(json_encode([
                    'entity' => 'card_stock',
                    'id' => $id,
                    'stock_date' => $this->normalizeDate($stored['STOCK_DATE'], 'STOCK_DATE'),
                    'old_available' => (int)$row['AVAILABLE'],
                    'total' => (int)$stored['TOTAL'],
                    'reserved' => (int)$stored['RESERVED'],
                    'available' => $storedAvailable,
                ], JSON_THROW_ON_ERROR), 'enplus_booking_stock');
            }
        });
    }

    private function runInTransaction(callable $operation): mixed
    {
        if ($this->transactionActive) {
            return $operation();
        }

        $connection = Application::getConnection();
        $connection->startTransaction();
        $this->transactionActive = true;

        try {
            $result = $operation();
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

        return $result;
    }

    private function reservationService(): ReservationService
    {
        return ServiceLocator::getInstance()->get(ReservationService::class);
    }

    private function validationService(): ValidationService
    {
        return ServiceLocator::getInstance()->get(ValidationService::class);
    }

    private function eventLogService(): EventLogService
    {
        $service = ServiceLocator::getInstance()->get(EventLogService::class);
        if (!$service instanceof EventLogService) {
            throw new RuntimeException('EventLogService is not registered');
        }

        return $service;
    }

    private function logBookingEvent(string $operation, int $bookingId, int $actorId, ?array $old): void
    {
        $new = BookingTable::getById($bookingId)->fetch();
        if (!is_array($new)) {
            throw new RuntimeException("BOOKING_NOT_FOUND_AFTER_UPDATE: {$bookingId}");
        }

        $this->eventLogService()->log($operation, 'booking', $bookingId, $actorId, $old, $new);
    }

    private function updateBooking(int $bookingId, array $fields): void
    {
        foreach (['DATE_FROM', 'DATE_TO', 'RETURN_DATE'] as $dateField) {
            if (isset($fields[$dateField])) {
                $fields[$dateField] = OrmDate::date($fields[$dateField]);
            }
        }

        $result = BookingTable::update($bookingId, $fields);
        if (!$result->isSuccess()) {
            throw new RuntimeException(implode('; ', $result->getErrorMessages()));
        }
    }

    private function assertStatus(array $booking, BookingStatus $expected): void
    {
        if (BookingStatus::from((string)$booking['STATUS']) !== $expected) {
            throw new \DomainException('WRONG_STATUS');
        }
    }

    private function decodeReservedDates(mixed $value): array
    {
        $dates = json_decode((string)$value, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($dates) || $dates === []) {
            throw new RuntimeException('RESERVED_DATES is empty');
        }

        return array_map(
            fn(mixed $date): string => $this->normalizeDate($date, 'RESERVED_DATES'),
            $dates
        );
    }

    private function createDateRange(string $dateFrom, string $dateTo): array
    {
        $dates = [];
        $current = new \DateTimeImmutable($dateFrom);
        $last = new \DateTimeImmutable($dateTo);

        while ($current <= $last) {
            $dates[] = $current->format('Y-m-d');
            $current = $current->modify('+1 day');
        }

        return $dates;
    }

    private function normalizeDate(mixed $value, string $field): string
    {
        if ($value instanceof \DateTimeInterface || $value instanceof \Bitrix\Main\Type\Date) {
            return $value->format('Y-m-d');
        }
        if (!is_string($value) || $value === '') {
            throw new \InvalidArgumentException("{$field} must be a date in Y-m-d format");
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if ($date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            throw new \InvalidArgumentException("{$field} must be a date in Y-m-d format");
        }

        return $value;
    }
}
