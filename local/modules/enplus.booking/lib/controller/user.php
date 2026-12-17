<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\BookingAccessController;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Service\EmployeeSearchService;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Type\DateTime;
use RuntimeException;

final class UserController extends Controller
{
    public function configureActions(): array
    {
        return [
            'search' => [
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['GET', 'POST']),
                ],
            ],
        ];
    }

    public function searchAction(string $q = ''): array
    {
        $this->requireR2();
        $service = ServiceLocator::getInstance()->get(EmployeeSearchService::class);
        if (!$service instanceof EmployeeSearchService) {
            throw new RuntimeException('EmployeeSearchService is not registered');
        }

        return $service->search($q);
    }

    private function requireR2(): void
    {
        date_default_timezone_set('Europe/Moscow');

        $userId = (int)$this->getCurrentUser()->getId();
        if (BookingAccessController::can($userId, ActionDictionary::ACTION_BOOKING_CREATE_FOR_OTHER)) {
            return;
        }

        $result = AccessLogTable::add([
            'USER_ID' => $userId,
            'ENDPOINT' => 'user.search',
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
