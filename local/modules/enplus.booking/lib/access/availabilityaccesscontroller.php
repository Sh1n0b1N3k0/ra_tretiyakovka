<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Access;

use Bitrix\Main\Access\AccessibleItem;
use Bitrix\Main\Access\BaseAccessController;
use Beta\Enplus\Booking\Access\Model\UserModel;
use Bitrix\Main\Access\User\AccessibleUser;

final class AvailabilityAccessController extends BaseAccessController
{
    protected function loadItem(?int $itemId = null): ?AccessibleItem
    {
        return null;
    }

    protected function loadUser(int $userId): AccessibleUser
    {
        return UserModel::createFromId($userId);
    }
}
