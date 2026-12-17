<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Access;

use Bitrix\Main\Access\User\AccessibleUser;

interface AccessPolicyInterface
{
    public function can(AccessibleUser $user, string $action): bool;

    public function getRole(AccessibleUser $user): string;

    public function getPermissionsForRole(string $role): array;
}
