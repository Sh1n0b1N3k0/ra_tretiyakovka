<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\AvailabilityAccessController;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Service\AvailabilityService;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Type\DateTime;
use RuntimeException;

final class AvailabilityController extends Controller
{
    public function configureActions(): array
    {
        return [
            'get' => [
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['GET', 'POST']),
                ],
            ],
        ];
    }

    public function getAction(int $qty, ?string $date_from = null): array
    {
        $this->requireAccess();
        $service = $this->getAvailabilityService();

        return [
            'dates' => $service->getMatrix($qty, $date_from),
            'return_date_preview' => $service->getReturnDatePreview($date_from),
        ];
    }

    private function getAvailabilityService(): AvailabilityService
    {
        $service = ServiceLocator::getInstance()->get(AvailabilityService::class);
        if (!$service instanceof AvailabilityService) {
            throw new RuntimeException('AvailabilityService is not registered');
        }

        return $service;
    }

    private function requireAccess(): void
    {
        date_default_timezone_set('Europe/Moscow');

        $userId = (int)$this->getCurrentUser()->getId();
        if (AvailabilityAccessController::can($userId, ActionDictionary::ACTION_AVAILABILITY_VIEW)) {
            return;
        }

        $result = AccessLogTable::add([
            'USER_ID' => $userId,
            'ENDPOINT' => 'availability.get',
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
