<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Service\AvailabilityService;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use RuntimeException;

final class AvailabilityController extends BaseController
{
    protected function actionDefinitions(): array
    {
        return [
            'get' => [
                'permission' => ActionDictionary::ACTION_AVAILABILITY_VIEW,
                'endpoint' => 'availability.get',
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['GET', 'POST']),
                ],
            ],
        ];
    }

    public function getAction(int $qty, ?string $date_from = null): array
    {
        $this->authorizeAction('get');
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
}
