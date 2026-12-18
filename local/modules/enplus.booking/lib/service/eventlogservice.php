<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Beta\Enplus\Booking\Access\BookingAccessPolicy;
use Beta\Enplus\Booking\Model\EventLogTable;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Type\DateTime;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

final class EventLogService
{
    private const DEFAULT_LIMIT = 50;
    private const MAX_LIMIT = 100;
    private const OPERATIONS = [
        'create',
        'update',
        'cancel',
        'issue',
        'close',
        'unissue',
        'unclose',
        'archive',
        'restore',
        'stock_edit',
    ];

    public function log(
        string $operation,
        string $entityType,
        int $entityId,
        int $actorId,
        ?array $old,
        ?array $new
    ): void {
        date_default_timezone_set('Europe/Moscow');

        if ($operation === '' || strlen($operation) > 32) {
            throw new InvalidArgumentException('INVALID_EVENT_OPERATION');
        }
        if (!in_array($entityType, ['booking', 'stock'], true) || $entityId < 1 || $actorId < 0) {
            throw new InvalidArgumentException('INVALID_EVENT_ENTITY_OR_ACTOR');
        }

        $result = EventLogTable::add([
            'TIMESTAMP' => new DateTime(),
            'ACTOR_ID' => $actorId,
            'ACTOR_ROLE' => $this->actorRole($actorId),
            'ENTITY_TYPE' => $entityType,
            'ENTITY_ID' => $entityId,
            'OPERATION' => $operation,
            'OLD_DATA' => $this->encode($old),
            'NEW_DATA' => $this->encode($new),
        ]);
        if (!$result->isSuccess()) {
            throw new RuntimeException(implode('; ', $result->getErrorMessages()));
        }
    }

    public function getList(array $parameters): array
    {
        date_default_timezone_set('Europe/Moscow');

        $filter = [];
        $operation = $parameters['operation'] ?? null;
        if ($operation !== null && $operation !== '') {
            if (!is_string($operation) || !in_array($operation, self::OPERATIONS, true)) {
                throw new InvalidArgumentException('INVALID_OPERATION');
            }
            $filter['=OPERATION'] = $operation;
        }

        $entityType = $parameters['entity_type'] ?? null;
        if ($entityType !== null && $entityType !== '') {
            if (!is_string($entityType) || !in_array($entityType, ['booking', 'stock'], true)) {
                throw new InvalidArgumentException('INVALID_ENTITY_TYPE');
            }
            $filter['=ENTITY_TYPE'] = $entityType;
        }

        $entityId = $this->normalizeOptionalId($parameters['entity_id'] ?? null, 'INVALID_ENTITY_ID');
        if ($entityId !== null) {
            $filter['=ENTITY_ID'] = $entityId;
        }
        $actorId = $this->normalizeOptionalId($parameters['actor_id'] ?? null, 'INVALID_ACTOR_ID', true);
        if ($actorId !== null) {
            $filter['=ACTOR_ID'] = $actorId;
        }

        $dateFrom = $this->normalizeDate($parameters['date_from'] ?? null);
        $dateTo = $this->normalizeDate($parameters['date_to'] ?? null);
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            throw new InvalidArgumentException('INVALID_DATE_RANGE');
        }
        if ($dateFrom !== null) {
            $filter['>=TIMESTAMP'] = $dateFrom . ' 00:00:00';
        }
        if ($dateTo !== null) {
            $filter['<=TIMESTAMP'] = $dateTo . ' 23:59:59';
        }

        $page = $this->normalizePositiveInt($parameters['page'] ?? 1, 'INVALID_PAGE');
        $limit = $this->normalizePositiveInt(
            $parameters['limit'] ?? self::DEFAULT_LIMIT,
            'INVALID_LIMIT',
            self::MAX_LIMIT
        );
        if ($page - 1 > intdiv(PHP_INT_MAX, $limit)) {
            throw new InvalidArgumentException('INVALID_PAGE');
        }
        $offset = ($page - 1) * $limit;

        $total = EventLogTable::getCount($filter);
        $rows = EventLogTable::getList([
            'select' => [
                'ID',
                'TIMESTAMP',
                'ACTOR_ID',
                'ACTOR_ROLE',
                'ENTITY_TYPE',
                'ENTITY_ID',
                'OPERATION',
                'OLD_DATA',
                'NEW_DATA',
            ],
            'filter' => $filter,
            'order' => ['TIMESTAMP' => 'DESC', 'ID' => 'DESC'],
            'limit' => $limit,
            'offset' => $offset,
        ])->fetchAll();

        return [
            'items' => array_map([$this, 'normalizeRow'], $rows),
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
        ];
    }

    private function normalizeOptionalId(mixed $value, string $error, bool $allowZero = false): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            $id = $value;
        } elseif (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            $id = (int)$value;
        } else {
            throw new InvalidArgumentException($error);
        }
        if ($id < 0 || (!$allowZero && $id === 0)) {
            throw new InvalidArgumentException($error);
        }

        return $id;
    }

    private function normalizePositiveInt(mixed $value, string $error, ?int $maximum = null): int
    {
        if (is_int($value)) {
            $number = $value;
        } elseif (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            $number = (int)$value;
        } else {
            throw new InvalidArgumentException($error);
        }
        if ($number < 1 || ($maximum !== null && $number > $maximum)) {
            throw new InvalidArgumentException($error);
        }

        return $number;
    }

    private function normalizeDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('INVALID_DATE_FILTER');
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
            throw new InvalidArgumentException('INVALID_DATE_FILTER');
        }

        return $value;
    }

    private function normalizeRow(array $row): array
    {
        return [
            'id' => (int)$row['ID'],
            'timestamp' => $this->formatTimestamp($row['TIMESTAMP']),
            'operation' => (string)$row['OPERATION'],
            'entity_type' => (string)$row['ENTITY_TYPE'],
            'entity_id' => (int)$row['ENTITY_ID'],
            'actor_id' => (int)$row['ACTOR_ID'],
            'actor_role' => (string)$row['ACTOR_ROLE'],
            'old_data' => $this->decodeJson($row['OLD_DATA']),
            'new_data' => $this->decodeJson($row['NEW_DATA']),
        ];
    }

    private function formatTimestamp(mixed $value): string
    {
        $timezone = new DateTimeZone('Europe/Moscow');
        $timestamp = $value instanceof \DateTimeInterface
            ? DateTimeImmutable::createFromInterface($value)
            : new DateTimeImmutable((string)$value, $timezone);

        return $timestamp->setTimezone($timezone)->format(DATE_ATOM);
    }

    private function decodeJson(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if (is_array($value)) {
            return $value;
        }

        return json_decode((string)$value, true, 512, JSON_THROW_ON_ERROR);
    }

    private function actorRole(int $actorId): string
    {
        if ($actorId === 0) {
            return 'system';
        }

        $policy = ServiceLocator::getInstance()->get(BookingAccessPolicy::class);
        if (!$policy instanceof BookingAccessPolicy) {
            throw new RuntimeException('BookingAccessPolicy is not registered');
        }

        return $policy->getRole(UserModel::createFromId($actorId));
    }

    private function encode(?array $data): ?string
    {
        if ($data === null) {
            return null;
        }

        return json_encode(
            $this->sanitize($data),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function sanitize(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if (!is_array($value)) {
            return is_scalar($value) || $value === null ? $value : '[non-scalar]';
        }

        $sanitized = [];
        foreach ($value as $key => $item) {
            if (is_string($key)
                && preg_match('/password|passwd|secret|token|api[_-]?key|authorization|cookie|credential/i', $key) === 1
            ) {
                $sanitized[$key] = '[redacted]';
                continue;
            }
            $sanitized[$key] = $this->sanitize($item);
        }

        return $sanitized;
    }
}
