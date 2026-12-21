<?php
declare(strict_types=1);

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Loader;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;

Loc::loadMessages(__FILE__);

class enplus_booking extends CModule
{
    public $MODULE_ID       = 'enplus.booking';
    public $MODULE_VERSION  = '1.0.0';
    public $MODULE_VERSION_DATE = '2026-12-16';
    public $MODULE_NAME     = 'Бронирование промо-карт';
    public $MODULE_DESCRIPTION = 'Модуль бронирования промо-карт Третьяковской галереи';
    public $PARTNER_NAME    = 'En+';
    public $PARTNER_URI     = '';

    public function DoInstall(): bool
    {
        ModuleManager::registerModule($this->MODULE_ID);

        if (!Loader::includeModule($this->MODULE_ID)) {
            throw new \RuntimeException('Cannot load module after registration: ' . $this->MODULE_ID);
        }

        $this->InstallDB();
        $this->InstallAgents();
        $this->InstallMailEvents();

        return true;
    }

    public function DoUninstall(): bool
    {
        $this->UnInstallAgents();
        $this->UnInstallDB();

        ModuleManager::unRegisterModule($this->MODULE_ID);

        return true;
    }

    public function InstallDB(): void
    {
        $db = Application::getConnection();
        $sql = file_get_contents(__DIR__ . '/db/mysql/install.sql');
        if ($sql === false) {
            throw new \RuntimeException('install.sql is not readable');
        }

        foreach ($db->parseSqlBatch($sql) as $statement) {
            $statement = trim((string)$statement);
            if ($statement !== '') {
                $db->query($statement);
            }
        }
    }

    public function UnInstallDB(): void
    {
        $db = Application::getConnection();
        $sql = file_get_contents(__DIR__ . '/db/mysql/uninstall.sql');
        if ($sql === false) {
            throw new \RuntimeException('uninstall.sql is not readable');
        }

        foreach ($db->parseSqlBatch($sql) as $statement) {
            $statement = trim((string)$statement);
            if ($statement !== '') {
                $db->query($statement);
            }
        }
    }

    public function InstallAgents(): void
    {
        // Notification agent: daily at 00:30 MSK
        \Beta\Enplus\Booking\Agent\NotificationAgent::register();

        // Overdue check agent: daily at 12:00 MSK
        \Beta\Enplus\Booking\Agent\OverdueAgent::register();
    }

    public function UnInstallAgents(): void
    {
        \CAgent::RemoveModuleAgents($this->MODULE_ID);
    }

    public function InstallMailEvents(): void
    {
        require_once __DIR__ . '/../lib/mail/mailtemplateinstaller.php';
        \Beta\Enplus\Booking\Mail\MailTemplateInstaller::install();
    }

    public function InstallPublicPages(): array
    {
        require_once __DIR__ . '/../lib/install/publicpagesinstaller.php';

        return \Beta\Enplus\Booking\Install\PublicPagesInstaller::install(
            (string)($_SERVER['DOCUMENT_ROOT'] ?? '')
        );
    }
}
