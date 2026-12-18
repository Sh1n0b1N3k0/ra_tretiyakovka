<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Service\EventLogService;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use RuntimeException;

final class EventLogController extends BaseController
{
    protected function actionDefinitions(): array
    {
        return [
            'list' => [
                'permission' => ActionDictionary::ACTION_EVENTLOG_VIEW,
                'endpoint' => 'eventlog.list',
                'prefilters' => [
                    new Authentication(),
                    new HttpMethod(['GET', 'POST']),
                ],
            ],
        ];
    }

    public function listAction(
        mixed $operation = null,
        mixed $entity_type = null,
        mixed $entity_id = null,
        mixed $actor_id = null,
        mixed $date_from = null,
        mixed $date_to = null,
        mixed $page = 1,
        mixed $limit = 50,
        array $filters = []
    ): array {
        $this->authorizeAction('list');

        return $this->getEventLogService()->getList([
            'operation' => $filters['operation'] ?? $operation,
            'entity_type' => $filters['entity_type'] ?? $entity_type,
            'entity_id' => $filters['entity_id'] ?? $entity_id,
            'actor_id' => $filters['actor_id'] ?? $actor_id,
            'date_from' => $filters['date_from'] ?? $date_from,
            'date_to' => $filters['date_to'] ?? $date_to,
            'page' => $filters['page'] ?? $page,
            'limit' => $filters['limit'] ?? $limit,
        ]);
    }

    private function getEventLogService(): EventLogService
    {
        $service = ServiceLocator::getInstance()->get(EventLogService::class);
        if (!$service instanceof EventLogService) {
            throw new RuntimeException('EventLogService is not registered');
        }

        return $service;
    }
}
