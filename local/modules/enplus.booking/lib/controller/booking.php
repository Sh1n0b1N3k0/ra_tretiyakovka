<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\BookingAccessController;
use Beta\Enplus\Booking\Dto\BookingDto;
use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\BookingService;
use Beta\Enplus\Booking\Service\AdminBoardService;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Type\DateTime;
use RuntimeException;

final class BookingController extends Controller
{
    public function configureActions(): array
    {
        return [
            'create' => [
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['POST']),
                    new Csrf(),
                ],
            ],
            'cancel' => [
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['POST']),
                    new Csrf(),
                ],
            ],
            'update' => [
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['POST']),
                    new Csrf(),
                ],
            ],
            'calcDeadline' => [
                'prefilters' => [new Authentication(), new HttpMethod(['POST']), new Csrf()],
            ],
            'reset' => [
                'prefilters' => [new Authentication(), new HttpMethod(['POST']), new Csrf()],
            ],
            'adminList' => [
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
        $userId = (int)$this->getCurrentUser()->getId();
        $ownerId = $owner_id > 0 ? $owner_id : $userId;
        $this->requireAccess(ActionDictionary::ACTION_BOOKING_CREATE);
        if ($ownerId !== $userId) {
            $this->requireAccess(ActionDictionary::ACTION_BOOKING_CREATE_FOR_OTHER);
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
        $this->requireAccess(ActionDictionary::ACTION_ADMIN_WORKSPACE, 'booking.adminList');

        $service = ServiceLocator::getInstance()->get(AdminBoardService::class);
        if (!$service instanceof AdminBoardService) {
            throw new RuntimeException('AdminBoardService is not registered');
        }

        return $service->getBoard();
    }

    public function cancelAction(int $id): array
    {
        if ($id < 1) {
            throw new \InvalidArgumentException('BOOKING_ID_REQUIRED');
        }

        $userId = (int)$this->getCurrentUser()->getId();
        $this->requireAccess(ActionDictionary::ACTION_BOOKING_CANCEL_OWN, 'booking.cancel');

        $booking = BookingTable::getById($id)->fetch();
        if (!is_array($booking)) {
            throw new RuntimeException("BOOKING_NOT_FOUND: {$id}");
        }

        if ((int)$booking['USER_ID'] !== $userId) {
            $this->requireAccess(ActionDictionary::ACTION_BOOKING_CANCEL, 'booking.cancel');
        }

        $this->getBookingService()->cancel($id, $userId);

        return [
            'bookingId' => $id,
            'status' => BookingStatus::Cancelled->value,
        ];
    }

    public function updateAction(int $id, string $date_from, string $date_to, int $card_qty): array
    {
        if ($id < 1) {
            throw new \InvalidArgumentException('BOOKING_ID_REQUIRED');
        }

        $userId = (int)$this->getCurrentUser()->getId();
        $this->requireAccess(ActionDictionary::ACTION_BOOKING_UPDATE_OWN, 'booking.update');
        $booking = BookingTable::getById($id)->fetch();
        if (!is_array($booking)) {
            throw new RuntimeException("BOOKING_NOT_FOUND: {$id}");
        }
        if ((int)$booking['OWNER_ID'] !== $userId) {
            $this->requireAccess(ActionDictionary::ACTION_BOOKING_UPDATE, 'booking.update');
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

    public function calcDeadlineAction(string $date_from, string $date_to): array
    {
        $this->requireAccess(ActionDictionary::ACTION_BOOKING_CREATE, 'booking.calcDeadline');
        $service = ServiceLocator::getInstance()->get(\Beta\Enplus\Booking\Service\ValidationService::class);

        return [
            'return_date' => $service->calcReturnDate($date_to)->format('Y-m-d'),
        ];
    }

    public function resetAction(string $form_key = ''): array
    {
        $userId = (int)$this->getCurrentUser()->getId();
        $this->requireAccess(ActionDictionary::ACTION_BOOKING_CREATE, 'booking.reset');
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

    private function requireAccess(string $action, string $endpoint = 'booking.create'): void
    {
        date_default_timezone_set('Europe/Moscow');

        $userId = (int)$this->getCurrentUser()->getId();
        if (BookingAccessController::can($userId, $action)) {
            return;
        }

        $result = AccessLogTable::add([
            'USER_ID' => $userId,
            'ENDPOINT' => $endpoint,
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
