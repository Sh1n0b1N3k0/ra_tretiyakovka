<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Service\EmployeeSearchService;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use RuntimeException;

final class UserController extends BaseController
{
    protected function actionDefinitions(): array
    {
        return [
            'search' => [
                'permission' => ActionDictionary::ACTION_BOOKING_CREATE_FOR_OTHER,
                'endpoint' => 'user.search',
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['GET', 'POST']),
                ],
            ],
        ];
    }

    public function searchAction(string $q = ''): array
    {
        $this->authorizeAction('search');
        $service = ServiceLocator::getInstance()->get(EmployeeSearchService::class);
        if (!$service instanceof EmployeeSearchService) {
            throw new RuntimeException('EmployeeSearchService is not registered');
        }

        return $service->search($q);
    }
}
