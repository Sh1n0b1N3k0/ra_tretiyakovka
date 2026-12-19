<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Access;

use Beta\Enplus\Booking\Access\Model\UserModel;
use Bitrix\Main\Access\User\AccessibleUser;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\EventManager;
use InvalidArgumentException;

final class BookingAccessPolicy implements AccessPolicyInterface
{
    public const ROLE_ANONYMOUS = 'anonymous';
    public const ROLE_R1 = 'R1';
    public const ROLE_R2 = 'R2';

    private const MODULE_ID = 'enplus.booking';

    private const R1_PERMISSIONS = [
        ActionDictionary::ACTION_AVAILABILITY_VIEW,
        ActionDictionary::ACTION_BOOKING_CREATE,
        ActionDictionary::ACTION_BOOKING_VIEW_OWN,
        ActionDictionary::ACTION_BOOKING_CANCEL_OWN,
        ActionDictionary::ACTION_BOOKING_UPDATE_OWN,
    ];

    private const R2_PERMISSIONS = [
        ActionDictionary::ACTION_ADMIN_WORKSPACE,
        ActionDictionary::ACTION_BOOKING_ISSUE,
        ActionDictionary::ACTION_BOOKING_UNISSUE,
        ActionDictionary::ACTION_BOOKING_CLOSE,
        ActionDictionary::ACTION_BOOKING_UNCLOSE,
        ActionDictionary::ACTION_BOOKING_RESTORE,
        ActionDictionary::ACTION_BOOKING_CANCEL,
        ActionDictionary::ACTION_BOOKING_UPDATE,
        ActionDictionary::ACTION_BOOKING_CREATE_FOR_OTHER,
        ActionDictionary::ACTION_NSI_VIEW,
        ActionDictionary::ACTION_NSI_EDIT,
        ActionDictionary::ACTION_EVENTLOG_VIEW,
    ];

    public static function register(): void
    {
        EventManager::getInstance()->addEventHandler(
            'main',
            'OnBuildGlobalMenu',
            [self::class, 'onBuildGlobalMenu']
        );
    }

    public static function onBuildGlobalMenu(array &$globalMenu, array &$moduleMenu): void
    {
        global $USER;

        $userId = is_object($USER) ? (int)$USER->GetID() : 0;
        $policy = ServiceLocator::getInstance()->get(self::class);

        if ($policy instanceof self && $policy->can(UserModel::createFromId($userId), ActionDictionary::ACTION_NSI_VIEW)) {
            return;
        }

        $moduleMenu = self::removeR2Items($moduleMenu);
    }

    public function can(AccessibleUser $user, string $action): bool
    {
        $role = $this->getRole($user);

        if ($role === self::ROLE_ANONYMOUS) {
            return false;
        }

        return in_array($action, $this->getPermissionsForRole($role), true);
    }

    public function getRole(AccessibleUser $user): string
    {
        if ($user->getUserId() <= 0) {
            return self::ROLE_ANONYMOUS;
        }

        if ($this->isR2($user)) {
            return self::ROLE_R2;
        }

        return self::ROLE_R1;
    }

    public function getPermissionsForRole(string $role): array
    {
        return match ($role) {
            self::ROLE_ANONYMOUS => [],
            self::ROLE_R1 => self::R1_PERMISSIONS,
            self::ROLE_R2 => array_merge(self::R1_PERMISSIONS, self::R2_PERMISSIONS),
            default => throw new InvalidArgumentException('Unknown access role: ' . $role),
        };
    }

    private function isR2(AccessibleUser $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $configuredGroups = (string)Option::get(self::MODULE_ID, 'access_r2_group_ids', '');

        if ($configuredGroups === '') {
            return false;
        }

        $groupIds = preg_split('/[\s,;]+/', $configuredGroups, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $groupCodes = array_map(
            static fn(string $groupId): string => 'G' . (int)$groupId,
            array_filter($groupIds, static fn(string $groupId): bool => ctype_digit($groupId) && (int)$groupId > 0)
        );

        return array_intersect($groupCodes, $user->getAccessCodes()) !== [];
    }

    private static function removeR2Items(array $items): array
    {
        foreach ($items as $key => $item) {
            $requiredRole = $item['ROLE_REQUIRED'] ?? $item['role_required'] ?? null;

            if ($requiredRole === self::ROLE_R2) {
                unset($items[$key]);
                continue;
            }

            if (isset($item['ITEMS']) && is_array($item['ITEMS'])) {
                $items[$key]['ITEMS'] = self::removeR2Items($item['ITEMS']);
            }
        }

        return $items;
    }
}
