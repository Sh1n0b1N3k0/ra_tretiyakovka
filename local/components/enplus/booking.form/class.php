<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\AvailabilityAccessController;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\AvailabilityService;
use Beta\Enplus\Booking\Service\OrmDate;
use Beta\Enplus\Booking\Service\UiAccessService;
use Beta\Enplus\Booking\Service\LayoutAssetService;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;

final class EnplusBookingFormComponent extends CBitrixComponent
{
    private const MODULE_ID = 'enplus.booking';

    public function executeComponent(): void
    {
        if (!Loader::includeModule(self::MODULE_ID)) {
            throw new RuntimeException('Module enplus.booking is not installed');
        }

        global $USER;
        $userId = (int)$USER->GetID();

        if (!AvailabilityAccessController::can($userId, ActionDictionary::ACTION_AVAILABILITY_VIEW)) {
            $this->denyAccess($userId);
        }

        $service = ServiceLocator::getInstance()->get(AvailabilityService::class);
        if (!$service instanceof AvailabilityService) {
            throw new RuntimeException('AvailabilityService is not registered');
        }

        $maxQuantity = (int)Option::get(self::MODULE_ID, 'limit_max_cards', 6);
        $editBooking = $this->arParams['BOOKING'] ?? null;
        $editBooking = is_array($editBooking) ? $editBooking : null;
        $quantity = (int)($editBooking['CARD_QTY'] ?? $this->arParams['QTY'] ?? 1);
        if ($quantity < 1 || $quantity > $maxQuantity) {
            $quantity = 1;
        }

        $dateFrom = isset($this->arParams['DATE_FROM']) && $this->arParams['DATE_FROM'] !== ''
            ? (string)$this->arParams['DATE_FROM']
            : null;

        $formTimeout = (int)Option::get(self::MODULE_ID, 'limit_form_timeout');
        if ($formTimeout < 1) {
            throw new RuntimeException('INVALID_FORM_TIMEOUT_CONFIGURATION');
        }
        $horizon = (int)Option::get(self::MODULE_ID, 'limit_horizon_days', 7);
        $deadlineHour = (int)Option::get(self::MODULE_ID, 'limit_deadline_hour', 16);
        $today = new DateTimeImmutable('today');
        $containerId = 'enplus-booking-form-' . spl_object_id($this);
        $activeCount = $editBooking === null ? BookingTable::getCount([
            '=OWNER_ID' => $userId,
            '=STATUS' => ['new', 'issued'],
        ]) : 0;
        $formKey = $editBooking === null
            ? (string)($this->arParams['FORM_KEY'] ?? 'booking-create')
            : 'booking-edit-' . (int)$editBooking['ID'];

        $this->registerLayoutAssets();
        $this->arResult = [
            'CONTAINER_ID' => $containerId,
            'QTY' => $quantity,
            'MAX_QTY' => $maxQuantity,
            'DATES' => array_map([$this, 'prepareDate'], $service->getMatrix($quantity, $dateFrom)),
            'RETURN_DATE_PREVIEW' => $service->getReturnDatePreview($dateFrom),
            'EDIT_BOOKING' => $editBooking === null ? null : $this->prepareEditBooking($editBooking),
            'FORM_TIMEOUT' => $formTimeout,
            'FORM_KEY' => $formKey,
            'USER_ID' => $userId,
            'HAS_ACTIVE_BOOKING' => $activeCount > 0,
            'TODAY' => $today->format('Y-m-d'),
            'MAX_DATE' => $today->modify("+{$horizon} days")->format('Y-m-d'),
            'DEADLINE_HOUR' => $deadlineHour,
            'UI_ACCESS' => $this->getUiAccess($userId),
        ];

        $this->includeComponentTemplate();
    }

    private function registerLayoutAssets(): void
    {
        $service = ServiceLocator::getInstance()->get(LayoutAssetService::class);
        if (!$service instanceof LayoutAssetService) {
            throw new RuntimeException('LayoutAssetService is not registered');
        }
        $service->register('/local/components/enplus/booking.form/templates/.default/layout.css');
    }

    private function getUiAccess(int $userId): array
    {
        $service = ServiceLocator::getInstance()->get(UiAccessService::class);
        if (!$service instanceof UiAccessService) {
            throw new RuntimeException('UiAccessService is not registered');
        }

        return $service->forUser($userId);
    }

    private function prepareEditBooking(array $booking): array
    {
        $reservedDates = $booking['RESERVED_DATES'] ?? [];
        if (!is_array($reservedDates)) {
            $reservedDates = json_decode((string)$reservedDates, true, 512, JSON_THROW_ON_ERROR);
        }

        return [
            'id' => (int)$booking['ID'],
            'dateFrom' => OrmDate::ymd($booking['DATE_FROM']),
            'dateTo' => OrmDate::ymd($booking['DATE_TO']),
            'cardQty' => (int)$booking['CARD_QTY'],
            'returnDate' => OrmDate::ymd($booking['RETURN_DATE']),
            'reservedDates' => $reservedDates,
            'userId' => (int)$booking['USER_ID'],
            'ownerId' => (int)$booking['OWNER_ID'],
        ];
    }

    private function prepareDate(array $entry): array
    {
        date_default_timezone_set('Europe/Moscow');

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $entry['date']);
        if ($date === false) {
            throw new RuntimeException('Invalid availability date');
        }

        $entry['display_date'] = $date->format('d.m.Y');

        return $entry;
    }

    private function denyAccess(int $userId): void
    {
        date_default_timezone_set('Europe/Moscow');

        $result = AccessLogTable::add([
            'USER_ID' => $userId,
            'ENDPOINT' => 'booking.form',
            'LOG_TIME' => new DateTime(),
            'IP' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            'USER_AGENT' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 512),
        ]);
        if (!$result->isSuccess()) {
            throw new RuntimeException(implode('; ', $result->getErrorMessages()));
        }

        Context::getCurrent()->getResponse()->setStatus(403);

        throw new AccessDeniedException('Access denied');
    }
}
