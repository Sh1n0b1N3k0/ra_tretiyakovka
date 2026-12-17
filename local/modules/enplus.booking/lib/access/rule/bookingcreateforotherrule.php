<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Access\Rule;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Bitrix\Main\Access\AccessibleItem;

final class BookingCreateForOtherRule extends BookingAccessRule
{
    public function execute(?AccessibleItem $item = null, mixed $params = null): bool
    {
        return $this->allows(ActionDictionary::ACTION_BOOKING_CREATE_FOR_OTHER);
    }
}
