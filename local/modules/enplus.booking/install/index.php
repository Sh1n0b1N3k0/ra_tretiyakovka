<?php
declare(strict_types=1);

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;

Loc::loadMessages(__FILE__);

class enplus_booking extends CModule
{
    public string $MODULE_ID       = 'enplus.booking';
    public string $MODULE_VERSION  = '1.0.0';
    public string $MODULE_VERSION_DATE = '2026-12-16';
    public string $MODULE_NAME     = 'Бронирование промо-карт';
    public string $MODULE_DESCRIPTION = 'Модуль бронирования промо-карт Третьяковской галереи';
    public string $PARTNER_NAME    = 'En+';
    public string $PARTNER_URI     = '';

    public function DoInstall(): bool
    {
        global $APPLICATION;

        $this->InstallDB();
        $this->InstallAgents();
        $this->InstallMailEvents();

        ModuleManager::registerModule($this->MODULE_ID);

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
        global $DB;

        $db = Application::getConnection();
        $sql = file_get_contents(__DIR__ . '/db/mysql/install.sql');

        // Execute each statement
        foreach (explode(';', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $db->query($statement);
            }
        }
    }

    public function UnInstallDB(): void
    {
        $db = Application::getConnection();
        $sql = file_get_contents(__DIR__ . '/db/mysql/uninstall.sql');
        foreach (explode(';', $sql) as $statement) {
            $statement = trim($statement);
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
}
