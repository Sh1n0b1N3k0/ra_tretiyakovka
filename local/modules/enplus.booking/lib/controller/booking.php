<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Dto\BookingDto;
use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\AdminBoardService;
use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use RuntimeException;

final class BookingController extends BaseController
{
    protected function actionDefinitions(): array
    {
        $writeFilters = [
            new Authentication(),
            new HttpMethod(['POST']),
            new Csrf(),
        ];

        return [
            'create' => [
                'permission' => ActionDictionary::ACTION_BOOKING_CREATE,
                'endpoint' => 'booking.create',
                'prefilters' => $writeFilters,
            ],
            'cancel' => [
                'permission' => ActionDictionary::ACTION_BOOKING_CANCEL_OWN,
                'endpoint' => 'booking.cancel',
                'prefilters' => $writeFilters,
            ],
            'update' => [
                'permission' => ActionDictionary::ACTION_BOOKING_UPDATE_OWN,
                'endpoint' => 'booking.update',
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['POST', 'PUT']),
                    new Csrf(),
                ],
            ],
            'calcDeadline' => [
                'permission' => ActionDictionary::ACTION_BOOKING_CREATE,
                'endpoint' => 'booking.calcDeadline',
                'prefilters' => $writeFilters,
            ],
            'reset' => [
                'permission' => ActionDictionary::ACTION_BOOKING_CREATE,
                'endpoint' => 'booking.reset',
                'prefilters' => $writeFilters,
            ],
            'myList' => [
                'permission' => ActionDictionary::ACTION_BOOKING_VIEW_OWN,
                'endpoint' => 'booking.myList',
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['GET', 'POST']),
                    new Csrf(),
                ],
            ],
            'adminList' => [
                'permission' => ActionDictionary::ACTION_ADMIN_WORKSPACE,
                'endpoint' => 'booking.adminList',
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['GET', 'POST']),
                ],
            ],
        ];
    }

    public function createAction(
        string $date_from,
        string $date_to,
        int $card_qty,
        int $owner_id = 0
    ): array {
        $this->authorizeAction('create');
        $userId = (int)$this->getCurrentUser()->getId();
        $ownerId = $owner_id > 0 ? $owner_id : $userId;
        if ($ownerId !== $userId) {
            $this->requirePermission(ActionDictionary::ACTION_BOOKING_CREATE_FOR_OTHER, 'booking.create');
        }

        $dto = new BookingDto(
            dateFrom: $date_from,
            dateTo: $date_to,
            cardQty: $card_qty,
            userId: $userId,
            ownerId: $ownerId
        );

        return $this->getBookingService()->createBooking($dto);
    }

    public function adminListAction(): array
    {
        $this->authorizeAction('adminList');
        $service = ServiceLocator::getInstance()->get(AdminBoardService::class);
        if (!$service instanceof AdminBoardService) {
            throw new RuntimeException('AdminBoardService is not registered');
        }

        return $service->getBoard();
    }

    public function cancelAction(int $id): array
    {
        $this->authorizeAction('cancel');
        if ($id < 1) {
            throw new \InvalidArgumentException('BOOKING_ID_REQUIRED');
        }

        $userId = (int)$this->getCurrentUser()->getId();
        $booking = BookingTable::getById($id)->fetch();
        if (!is_array($booking)) {
            throw new RuntimeException("BOOKING_NOT_FOUND: {$id}");
        }

        if ((int)$booking['OWNER_ID'] !== $userId && (int)$booking['USER_ID'] !== $userId) {
            $this->requirePermission(ActionDictionary::ACTION_BOOKING_CANCEL, 'booking.cancel');
        }

        $this->getBookingService()->cancel($id, $userId);

        return [
            'bookingId' => $id,
            'status' => BookingStatus::Cancelled->value,
        ];
    }

    public function updateAction(int $id, string $date_from, string $date_to, int $card_qty): array
    {
        $this->authorizeAction('update');
        if ($id < 1) {
            throw new \InvalidArgumentException('BOOKING_ID_REQUIRED');
        }

        $userId = (int)$this->getCurrentUser()->getId();
        $booking = BookingTable::getById($id)->fetch();
        if (!is_array($booking)) {
            throw new RuntimeException("BOOKING_NOT_FOUND: {$id}");
        }
        if ((int)$booking['OWNER_ID'] !== $userId) {
            $this->requirePermission(ActionDictionary::ACTION_BOOKING_UPDATE, 'booking.update');
        }

        $dto = new BookingDto(
            dateFrom: $date_from,
            dateTo: $date_to,
            cardQty: $card_qty,
            userId: (int)$booking['USER_ID'],
            ownerId: (int)$booking['OWNER_ID']
        );

        return $this->getBookingService()->update($id, $dto, $userId);
    }

    public function myListAction(): array
    {
        $this->authorizeAction('myList');

        return $this->getBookingService()->getMyList((int)$this->getCurrentUser()->getId());
    }

    public function calcDeadlineAction(string $date_from, string $date_to): array
    {
        $this->authorizeAction('calcDeadline');
        $service = ServiceLocator::getInstance()->get(\Beta\Enplus\Booking\Service\ValidationService::class);

        return [
            'return_date' => $service->calcReturnDate($date_to)->format('Y-m-d'),
        ];
    }

    public function resetAction(string $form_key = ''): array
    {
        $userId = (int)$this->getCurrentUser()->getId();
        $this->authorizeAction('reset');
        unset($_SESSION['enplus.booking.draft'][$userId][$form_key]);

        return ['reset' => true];
    }

    private function getBookingService(): BookingService
    {
        $service = ServiceLocator::getInstance()->get(BookingService::class);
        if (!$service instanceof BookingService) {
            throw new RuntimeException('BookingService is not registered');
        }

        return $service;
    }
}
