<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\AdminAccessController;
use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Type\DateTime;
use RuntimeException;

final class AdminController extends Controller
{
    public function configureActions(): array
    {
        return [
            'issue' => [
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['POST']),
                    new Csrf(),
                ],
            ],
            'close' => [
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['POST']),
                    new Csrf(),
                ],
            ],
            'unclose' => [
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['POST']),
                    new Csrf(),
                ],
            ],
            'unissue' => [
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['POST']),
                    new Csrf(),
                ],
            ],
            'restore' => [
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['POST']),
                    new Csrf(),
                ],
            ],
        ];
    }

    public function issueAction(int $id): array
    {
        $this->requireR2(ActionDictionary::ACTION_BOOKING_ISSUE);
        $this->getBookingService()->issue($id, $this->actorId());

        return [
            'bookingId' => $id,
            'status' => BookingStatus::Issued->value,
        ];
    }

    public function closeAction(int $id): array
    {
        $this->requireR2(ActionDictionary::ACTION_BOOKING_CLOSE, 'admin.close');
        $this->getBookingService()->close($id, $this->actorId());

        return [
            'bookingId' => $id,
            'status' => BookingStatus::Closed->value,
        ];
    }

    public function uncloseAction(int $id): array
    {
        $this->requireR2(ActionDictionary::ACTION_BOOKING_UNCLOSE, 'admin.unclose');
        $this->getBookingService()->unclose($id, $this->actorId());

        return [
            'bookingId' => $id,
            'status' => BookingStatus::Issued->value,
        ];
    }

    public function unissueAction(int $id): array
    {
        $this->requireR2(ActionDictionary::ACTION_BOOKING_UNISSUE, 'admin.unissue');
        $this->getBookingService()->unissue($id, $this->actorId());

        return [
            'bookingId' => $id,
            'status' => BookingStatus::New->value,
        ];
    }

    public function restoreAction(int $id): array
    {
        $this->requireR2(ActionDictionary::ACTION_BOOKING_RESTORE, 'admin.restore');
        $this->getBookingService()->restore($id, $this->actorId());

        return [
            'bookingId' => $id,
            'status' => BookingStatus::New->value,
        ];
    }

    private function actorId(): int
    {
        return (int)$this->getCurrentUser()->getId();
    }

    private function getBookingService(): BookingService
    {
        $service = ServiceLocator::getInstance()->get(BookingService::class);
        if (!$service instanceof BookingService) {
            throw new RuntimeException('BookingService is not registered');
        }

        return $service;
    }

    private function requireR2(string $action, string $endpoint = 'admin.issue'): void
    {
        date_default_timezone_set('Europe/Moscow');

        $userId = (int)$this->getCurrentUser()->getId();
        if (AdminAccessController::can($userId, $action)) {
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
