<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Access\Rule;

use Bitrix\Main\Access\AccessibleItem;
use Bitrix\Main\Access\Rule\AbstractRule;

final class AvailabilityViewRule extends AbstractRule
{
    public function execute(?AccessibleItem $item = null, mixed $params = null): bool
    {
        return $this->user->getId() > 0;
    }
}
