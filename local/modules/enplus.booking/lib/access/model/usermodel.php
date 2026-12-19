<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Access\Model;

use Bitrix\Main\Access\User\UserModel as BaseUserModel;

final class UserModel extends BaseUserModel
{
    public function getRoles(): array
    {
        return [];
    }

    public function getPermission(string $permissionId): ?int
    {
        return null;
    }
}
