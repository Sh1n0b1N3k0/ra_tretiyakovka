<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\AdminAccessController;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Service\EventLogService;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Type\DateTime;
use RuntimeException;

final class EventLogController extends Controller
{
    public function configureActions(): array
    {
        return [
            'list' => [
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
        $this->requireR2();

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

    private function requireR2(): void
    {
        date_default_timezone_set('Europe/Moscow');

        $userId = (int)$this->getCurrentUser()->getId();
        if (AdminAccessController::can($userId, ActionDictionary::ACTION_EVENTLOG_VIEW)) {
            return;
        }

        $result = AccessLogTable::add([
            'USER_ID' => $userId,
            'ENDPOINT' => 'eventlog.list',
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
