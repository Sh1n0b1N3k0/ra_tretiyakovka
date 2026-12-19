<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Import\UnsupportedCalendarFormatException;
use Beta\Enplus\Booking\Service\CalendarImportService;
use Beta\Enplus\Booking\Service\NsiService;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use RuntimeException;

final class NsiController extends BaseController
{
    protected function actionDefinitions(): array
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
            'stockList' => [
                'permission' => ActionDictionary::ACTION_NSI_VIEW,
                'endpoint' => 'nsi.stock.list',
                'prefilters' => $readFilters,
            ],
            'stockGet' => [
                'permission' => ActionDictionary::ACTION_NSI_VIEW,
                'endpoint' => 'nsi.stock.get',
                'prefilters' => $readFilters,
            ],
            'stockUpdate' => [
                'permission' => ActionDictionary::ACTION_NSI_EDIT,
                'endpoint' => 'nsi.stock.update',
                'prefilters' => $writeFilters,
            ],
            'closeddateAdd' => [
                'permission' => ActionDictionary::ACTION_NSI_EDIT,
                'endpoint' => 'nsi.closeddate.add',
                'prefilters' => $writeFilters,
            ],
            'closeddateDelete' => [
                'permission' => ActionDictionary::ACTION_NSI_EDIT,
                'endpoint' => 'nsi.closeddate.delete',
                'prefilters' => $writeFilters,
            ],
            'settingsGet' => [
                'permission' => ActionDictionary::ACTION_NSI_VIEW,
                'endpoint' => 'nsi.settings.get',
                'prefilters' => $readFilters,
            ],
            'settingsUpdate' => [
                'permission' => ActionDictionary::ACTION_NSI_EDIT,
                'endpoint' => 'nsi.settings.update',
                'prefilters' => $writeFilters,
            ],
            'vkemailUpdate' => [
                'permission' => ActionDictionary::ACTION_NSI_EDIT,
                'endpoint' => 'nsi.vkemail.update',
                'prefilters' => $writeFilters,
            ],
            'testEmail' => [
                'permission' => ActionDictionary::ACTION_NSI_EDIT,
                'endpoint' => 'nsi.testEmail',
                'prefilters' => $uploadFilters,
            ],
            'calendarUpload' => [
                'permission' => ActionDictionary::ACTION_NSI_EDIT,
                'endpoint' => 'nsi.calendar.upload',
                'prefilters' => $uploadFilters,
            ],
        ];
    }

    public function stockListAction(?string $date_from = null, ?string $date_to = null): array
    {
        $this->authorizeAction('stockList');

        return [
            'items' => $this->getNsiService()->getStock($date_from, $date_to),
        ];
    }

    public function stockGetAction(string $date): array
    {
        $this->authorizeAction('stockGet');

        return $this->getNsiService()->getStockByDate($date);
    }

    public function stockUpdateAction(string $date, int $total): array
    {
        $this->authorizeAction('stockUpdate');

        return $this->getNsiService()->updateStock($date, $total, (int)$this->getCurrentUser()->getId());
    }

    public function closeddateAddAction(string $date): array
    {
        $this->authorizeAction('closeddateAdd');

        return $this->getNsiService()->addClosedDate($date);
    }

    public function closeddateDeleteAction(string $date): array
    {
        $this->authorizeAction('closeddateDelete');

        return $this->getNsiService()->deleteClosedDate($date);
    }

    public function settingsGetAction(): array
    {
        $this->authorizeAction('settingsGet');

        return $this->getNsiService()->getLimits();
    }

    public function settingsUpdateAction(array $settings): array
    {
        $this->authorizeAction('settingsUpdate');

        return $this->getNsiService()->updateLimits($settings);
    }

    public function vkemailUpdateAction($emails = null): array
    {
        $this->authorizeAction('vkemailUpdate');

        return $this->getNsiService()->updateVkEmails($emails);
    }

    public function testEmailAction(): array
    {
        $this->authorizeAction('testEmail');

        return $this->getNsiService()->sendTestEmail();
    }

    public function calendarUploadAction(bool $apply = false): array
    {
        $this->authorizeAction('calendarUpload');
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
}
