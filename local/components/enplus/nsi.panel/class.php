<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\NsiAccessController;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Service\NsiService;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;

final class EnplusNsiPanelComponent extends CBitrixComponent
{
    public function executeComponent(): void
    {
        if (!Loader::includeModule('enplus.booking')) {
            throw new RuntimeException('Module enplus.booking is not installed');
        }

        global $USER;
        $userId = (int)$USER->GetID();

        if (!NsiAccessController::can($userId, ActionDictionary::ACTION_NSI_VIEW)) {
            $this->denyAccess($userId);
        }

        $service = ServiceLocator::getInstance()->get(NsiService::class);

        if (!$service instanceof NsiService) {
            throw new RuntimeException('NsiService is not registered');
        }

        $this->arResult = [
            'CONTAINER_ID' => 'enplus-nsi-panel-' . spl_object_id($this),
            'STOCKS' => array_map([$this, 'prepareStock'], $service->getStock()),
        ];

        $this->includeComponentTemplate();
    }

    private function prepareStock(array $stock): array
    {
        date_default_timezone_set('Europe/Moscow');

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $stock['date']);

        if ($date === false) {
            throw new RuntimeException('Invalid stock date');
        }

        $stock['display_date'] = $date->format('d.m.Y');

        return $stock;
    }

    private function denyAccess(int $userId): void
    {
        date_default_timezone_set('Europe/Moscow');

        $result = AccessLogTable::add([
            'USER_ID' => $userId,
            'ENDPOINT' => 'nsi.panel',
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
