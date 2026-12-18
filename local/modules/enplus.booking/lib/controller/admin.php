<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use RuntimeException;

final class AdminController extends BaseController
{
    protected function actionDefinitions(): array
    {
        $writeFilters = [
            new Authentication(),
            new HttpMethod(['POST']),
            new Csrf(),
        ];

        return [
            'issue' => [
                'permission' => ActionDictionary::ACTION_BOOKING_ISSUE,
                'endpoint' => 'admin.issue',
                'prefilters' => $writeFilters,
            ],
            'close' => [
                'permission' => ActionDictionary::ACTION_BOOKING_CLOSE,
                'endpoint' => 'admin.close',
                'prefilters' => $writeFilters,
            ],
            'unclose' => [
                'permission' => ActionDictionary::ACTION_BOOKING_UNCLOSE,
                'endpoint' => 'admin.unclose',
                'prefilters' => $writeFilters,
            ],
            'unissue' => [
                'permission' => ActionDictionary::ACTION_BOOKING_UNISSUE,
                'endpoint' => 'admin.unissue',
                'prefilters' => $writeFilters,
            ],
            'restore' => [
                'permission' => ActionDictionary::ACTION_BOOKING_RESTORE,
                'endpoint' => 'admin.restore',
                'prefilters' => $writeFilters,
            ],
        ];
    }

    public function issueAction(int $id): array
    {
        $this->authorizeAction('issue');
        $this->getBookingService()->issue($id, $this->actorId());

        return [
            'bookingId' => $id,
            'status' => BookingStatus::Issued->value,
        ];
    }

    public function closeAction(int $id): array
    {
        $this->authorizeAction('close');
        $this->getBookingService()->close($id, $this->actorId());

        return [
            'bookingId' => $id,
            'status' => BookingStatus::Closed->value,
        ];
    }

    public function uncloseAction(int $id): array
    {
        $this->authorizeAction('unclose');
        $this->getBookingService()->unclose($id, $this->actorId());

        return [
            'bookingId' => $id,
            'status' => BookingStatus::Issued->value,
        ];
    }

    public function unissueAction(int $id): array
    {
        $this->authorizeAction('unissue');
        $this->getBookingService()->unissue($id, $this->actorId());

        return [
            'bookingId' => $id,
            'status' => BookingStatus::New->value,
        ];
    }

    public function restoreAction(int $id): array
    {
        $this->authorizeAction('restore');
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
}
