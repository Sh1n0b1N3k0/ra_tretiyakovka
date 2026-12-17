<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Beta\Enplus\Booking\Model\BookingTable;
use Bitrix\Main\UserTable;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;

final class AdminBoardService
{
    public function getBoard(): array
    {
        date_default_timezone_set('Europe/Moscow');

        $serverTime = new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow'));
        $new = $this->fetchRows(['new'], ['DATE_FROM' => 'ASC', 'ID' => 'ASC']);
        $issued = $this->fetchRows(['issued'], ['RETURN_DATE' => 'ASC', 'ID' => 'ASC']);
        $done = $this->fetchRows(
            ['closed', 'cancelled'],
            ['UPDATED_AT' => 'DESC', 'ID' => 'DESC']
        );
        $users = $this->loadUsers(array_merge($new, $issued, $done));

        return [
            'new' => array_map(fn(array $row): array => $this->normalizeRow($row, $users, $serverTime), $new),
            'issued' => array_map(fn(array $row): array => $this->normalizeRow($row, $users, $serverTime), $issued),
            'done' => array_map(fn(array $row): array => $this->normalizeRow($row, $users, $serverTime), $done),
            'server_time' => $serverTime->format(DATE_ATOM),
        ];
    }

    private function fetchRows(array $statuses, array $order): array
    {
        return BookingTable::getList([
            'filter' => ['=STATUS' => $statuses],
            'select' => [
                'ID',
                'USER_ID',
                'OWNER_ID',
                'DATE_FROM',
                'DATE_TO',
                'RETURN_DATE',
                'CARD_QTY',
                'STATUS',
                'ISSUED_AT',
                'RETURNED_AT',
                'IS_OVERDUE',
                'CREATED_AT',
                'UPDATED_AT',
            ],
            'order' => $order,
        ])->fetchAll();
    }

    private function loadUsers(array $rows): array
    {
        $ids = [];

        foreach ($rows as $row) {
            $ids[(int)$row['USER_ID']] = true;
            $ids[(int)$row['OWNER_ID']] = true;
        }

        if ($ids === []) {
            return [];
        }

        $result = UserTable::getList([
            'filter' => ['=ID' => array_keys($ids)],
            'select' => ['ID', 'EMAIL', 'NAME', 'LAST_NAME', 'LOGIN'],
        ])->fetchAll();
        $users = [];

        foreach ($result as $user) {
            $users[(int)$user['ID']] = $user;
        }

        return $users;
    }

    private function normalizeRow(array $row, array $users, DateTimeImmutable $serverTime): array
    {
        $ownerId = (int)$row['OWNER_ID'];
        $initiatorId = (int)$row['USER_ID'];
        $owner = $users[$ownerId] ?? [];
        $initiator = $users[$initiatorId] ?? [];
        $createdAt = $this->formatDateTime($row['CREATED_AT'] ?? null);

        return [
            'id' => (int)$row['ID'],
            'status' => (string)$row['STATUS'],
            'owner_id' => $ownerId,
            'owner_name' => $this->userName($owner),
            'owner_email' => (string)($owner['EMAIL'] ?? ''),
            'initiator_id' => $initiatorId,
            'initiator_name' => $this->userName($initiator),
            'initiator_email' => (string)($initiator['EMAIL'] ?? ''),
            'date_from' => $this->formatDate($row['DATE_FROM']),
            'date_to' => $this->formatDate($row['DATE_TO']),
            'return_date' => $this->formatDate($row['RETURN_DATE']),
            'card_qty' => (int)$row['CARD_QTY'],
            'created_at' => $createdAt,
            'createdAt' => $createdAt,
            'is_sla_overdue' => $this->isSlaOverdue((string)$row['STATUS'], $createdAt, $serverTime),
            'is_overdue' => (string)($row['IS_OVERDUE'] ?? 'N') === 'Y',
            'isOverdue' => (string)($row['IS_OVERDUE'] ?? 'N') === 'Y',
            'updated_at' => $this->formatDateTime($row['UPDATED_AT'] ?? null),
            'issued_at' => $this->formatDateTime($row['ISSUED_AT'] ?? null),
            'returned_at' => $this->formatDateTime($row['RETURNED_AT'] ?? null),
        ];
    }

    private function isSlaOverdue(string $status, ?string $createdAt, DateTimeImmutable $serverTime): bool
    {
        date_default_timezone_set('Europe/Moscow');

        if ($status !== 'new' || $createdAt === null) {
            return false;
        }

        $created = new DateTimeImmutable($createdAt);

        return $serverTime->getTimestamp() - $created->getTimestamp() > 86400;
    }

    private function userName(array $user): string
    {
        $name = trim((string)($user['NAME'] ?? '') . ' ' . (string)($user['LAST_NAME'] ?? ''));

        if ($name !== '') {
            return $name;
        }

        return (string)($user['LOGIN'] ?? $user['EMAIL'] ?? '');
    }

    private function formatDate(mixed $value): string
    {
        date_default_timezone_set('Europe/Moscow');

        if ($value instanceof DateTimeInterface || (is_object($value) && method_exists($value, 'format'))) {
            return $value->format('Y-m-d');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$value);

        if ($date === false) {
            throw new RuntimeException('Invalid admin board date');
        }

        return $date->format('Y-m-d');
    }

    private function formatDateTime(mixed $value): ?string
    {
        date_default_timezone_set('Europe/Moscow');

        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeInterface || (is_object($value) && method_exists($value, 'format'))) {
            return $value->format(DATE_ATOM);
        }

        $date = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            (string)$value,
            new DateTimeZone('Europe/Moscow')
        );

        if ($date === false) {
            throw new RuntimeException('Invalid admin board datetime');
        }

        return $date->format(DATE_ATOM);
    }
}
