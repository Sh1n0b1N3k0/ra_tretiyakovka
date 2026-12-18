<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Beta\Enplus\Booking\Access\BookingAccessPolicy;
use Beta\Enplus\Booking\Model\EventLogTable;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Type\DateTime;
use InvalidArgumentException;
use RuntimeException;

final class EventLogService
{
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
