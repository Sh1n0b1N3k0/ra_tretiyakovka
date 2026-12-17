<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Access\Rule;

use Beta\Enplus\Booking\Access\AccessPolicyInterface;
use Beta\Enplus\Booking\Access\BookingAccessPolicy;
use Bitrix\Main\Access\Rule\AbstractRule;
use Bitrix\Main\DI\ServiceLocator;
use RuntimeException;

abstract class BookingAccessRule extends AbstractRule
{
    protected function allows(string $action): bool
    {
        $policy = ServiceLocator::getInstance()->get(BookingAccessPolicy::class);

        if (!$policy instanceof AccessPolicyInterface) {
            throw new RuntimeException('BookingAccessPolicy is not registered');
        }

        return $policy->can($this->user, $action);
    }
}
