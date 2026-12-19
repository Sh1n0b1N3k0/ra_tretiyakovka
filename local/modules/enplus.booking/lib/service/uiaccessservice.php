<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Beta\Enplus\Booking\Access\AccessPolicyInterface;
use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\BookingAccessPolicy;
use Beta\Enplus\Booking\Access\Model\UserModel;
use Bitrix\Main\DI\ServiceLocator;
use RuntimeException;

final class UiAccessService
{
    private const UI_PERMISSIONS = [
        ActionDictionary::ACTION_AVAILABILITY_VIEW,
        ActionDictionary::ACTION_BOOKING_CREATE,
        ActionDictionary::ACTION_BOOKING_VIEW_OWN,
        ActionDictionary::ACTION_BOOKING_CANCEL_OWN,
        ActionDictionary::ACTION_BOOKING_UPDATE_OWN,
        ActionDictionary::ACTION_ADMIN_WORKSPACE,
        ActionDictionary::ACTION_BOOKING_ISSUE,
        ActionDictionary::ACTION_BOOKING_CLOSE,
        ActionDictionary::ACTION_BOOKING_UNISSUE,
        ActionDictionary::ACTION_BOOKING_UNCLOSE,
        ActionDictionary::ACTION_BOOKING_RESTORE,
        ActionDictionary::ACTION_BOOKING_CANCEL,
        ActionDictionary::ACTION_BOOKING_UPDATE,
        ActionDictionary::ACTION_BOOKING_CREATE_FOR_OTHER,
        ActionDictionary::ACTION_NSI_VIEW,
        ActionDictionary::ACTION_NSI_EDIT,
        ActionDictionary::ACTION_EVENTLOG_VIEW,
    ];

    public function forUser(int $userId): array
    {
        $policy = ServiceLocator::getInstance()->get(BookingAccessPolicy::class);
        if (!$policy instanceof AccessPolicyInterface) {
            throw new RuntimeException('BookingAccessPolicy is not registered');
        }

        $user = UserModel::createFromId($userId);
        $permissions = [];
        foreach (self::UI_PERMISSIONS as $permission) {
            $permissions[$permission] = $policy->can($user, $permission);
        }

        return [
            'role' => $policy->getRole($user),
            'userId' => $userId,
            'permissions' => $permissions,
        ];
    }
}
