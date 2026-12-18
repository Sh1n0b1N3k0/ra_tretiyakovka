<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\BookingAccessController;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Service\BookingService;
use Beta\Enplus\Booking\Service\LayoutAssetService;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;

final class EnplusBookingMyComponent extends CBitrixComponent
{
    public function executeComponent(): void
    {
        if (!Loader::includeModule('enplus.booking')) {
            throw new RuntimeException('Module enplus.booking is not installed');
        }

        global $USER;
        $userId = (int)$USER->GetID();
        if (!BookingAccessController::can($userId, ActionDictionary::ACTION_BOOKING_VIEW_OWN)) {
            $this->denyAccess($userId);
        }

        $this->registerLayoutAssets();
        $service = ServiceLocator::getInstance()->get(BookingService::class);
        if (!$service instanceof BookingService) {
            throw new RuntimeException('BookingService is not registered');
        }

        $this->arResult = $service->getMyList($userId);
        $this->arResult['CONTAINER_ID'] = 'enplus-booking-my-' . spl_object_id($this);
        $this->includeComponentTemplate();
    }

    private function registerLayoutAssets(): void
    {
        $service = ServiceLocator::getInstance()->get(LayoutAssetService::class);
        if (!$service instanceof LayoutAssetService) {
            throw new RuntimeException('LayoutAssetService is not registered');
        }
        $service->register('/local/components/enplus/booking.my/templates/default/layout.css');
    }

    private function denyAccess(int $userId): void
    {
        date_default_timezone_set('Europe/Moscow');
        $result = AccessLogTable::add([
            'USER_ID' => $userId,
            'ENDPOINT' => 'booking.my',
            'LOG_TIME' => new DateTime(),
            'IP' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            'USER_AGENT' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 512),
        ]);
        if (!$result->isSuccess()) {
            throw new RuntimeException(implode('; ', $result->getErrorMessages()));
        }
        Context::getCurrent()->getResponse()->setStatus(403);

        throw new AccessDeniedException('Access denied', 403);
    }
}
