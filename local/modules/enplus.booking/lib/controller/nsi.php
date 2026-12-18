<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\NsiAccessController;
use Beta\Enplus\Booking\Import\UnsupportedCalendarFormatException;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Service\CalendarImportService;
use Beta\Enplus\Booking\Service\NsiService;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Type\DateTime;
use RuntimeException;

final class NsiController extends Controller
{
    public function configureActions(): array
    {
        $readFilters = [
            new Authentication(),
            new HttpMethod(['GET', 'POST']),
        ];
        $writeFilters = [
            new Authentication(),
            new HttpMethod(['POST', 'PUT', 'DELETE']),
            new Csrf(),
        ];
        $uploadFilters = [
            new Authentication(),
            new HttpMethod(['POST']),
            new Csrf(),
        ];

        return [
            'stockList' => ['prefilters' => $readFilters],
            'stockGet' => ['prefilters' => $readFilters],
            'stockUpdate' => ['prefilters' => $writeFilters],
            'closeddateAdd' => ['prefilters' => $writeFilters],
            'closeddateDelete' => ['prefilters' => $writeFilters],
            'settingsGet' => ['prefilters' => $readFilters],
            'settingsUpdate' => ['prefilters' => $writeFilters],
            'testEmail' => ['prefilters' => $uploadFilters],
            'calendarUpload' => ['prefilters' => $uploadFilters],
        ];
    }

    public function stockListAction(?string $date_from = null, ?string $date_to = null): array
    {
        $this->requireR2('nsi.stock.list');

        return [
            'items' => $this->getNsiService()->getStock($date_from, $date_to),
        ];
    }

    public function stockGetAction(string $date): array
    {
        $this->requireR2('nsi.stock.get');

        return $this->getNsiService()->getStockByDate($date);
    }

    public function stockUpdateAction(string $date, int $total): array
    {
        $this->requireR2('nsi.stock.update');

        return $this->getNsiService()->updateStock($date, $total, (int)$this->getCurrentUser()->getId());
    }

    public function closeddateAddAction(string $date): array
    {
        $this->requireR2('nsi.closeddate.add');

        return $this->getNsiService()->addClosedDate($date);
    }

    public function closeddateDeleteAction(string $date): array
    {
        $this->requireR2('nsi.closeddate.delete');

        return $this->getNsiService()->deleteClosedDate($date);
    }

    public function settingsGetAction(): array
    {
        $this->requireR2('nsi.settings.get');

        return $this->getNsiService()->getLimits();
    }

    public function settingsUpdateAction(array $settings): array
    {
        $this->requireR2('nsi.settings.update');

        return $this->getNsiService()->updateLimits($settings);
    }

    public function testEmailAction(): array
    {
        $this->requireR2('nsi.testEmail');

        return $this->getNsiService()->sendTestEmail();
    }

    public function calendarUploadAction(bool $apply = false): array
    {
        $this->requireR2('nsi.calendar.upload');

        $file = $_FILES['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new UnsupportedCalendarFormatException();
        }
        $path = (string)($file['tmp_name'] ?? '');
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            throw new UnsupportedCalendarFormatException();
        }
        $content = file_get_contents($path);
        if (!is_string($content) || trim($content) === '') {
            throw new UnsupportedCalendarFormatException();
        }

        return $this->getCalendarImportService()->import($content, $apply);
    }

    private function getCalendarImportService(): CalendarImportService
    {
        $service = ServiceLocator::getInstance()->get(CalendarImportService::class);
        if (!$service instanceof CalendarImportService) {
            throw new RuntimeException('CalendarImportService is not registered');
        }

        return $service;
    }

    private function getNsiService(): NsiService
    {
        $service = ServiceLocator::getInstance()->get(NsiService::class);

        if (!$service instanceof NsiService) {
            throw new RuntimeException('NsiService is not registered');
        }

        return $service;
    }

    private function requireR2(string $endpoint): void
    {
        date_default_timezone_set('Europe/Moscow');

        $userId = (int)$this->getCurrentUser()->getId();

        if (NsiAccessController::can($userId, ActionDictionary::ACTION_NSI_EDIT)) {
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
