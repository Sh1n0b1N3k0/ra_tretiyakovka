<?php
declare(strict_types=1);

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;

Loc::loadMessages(__FILE__);

class tretyakovka_booking extends CModule
{
    public string $MODULE_ID       = 'tretyakovka.booking';
    public string $MODULE_VERSION  = '1.0.0';
    public string $MODULE_VERSION_DATE = '2026-12-16';
    public string $MODULE_NAME     = 'Бронирование промо-карт';
    public string $MODULE_DESCRIPTION = 'Модуль бронирования промо-карт Третьяковской галереи';
    public string $PARTNER_NAME    = 'Tretyakovka';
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
        \CAgent::AddAgent(
            '\\Tretyakovka\\Booking\\Agent\\NotificationAgent::run();',
            $this->MODULE_ID,
            'Y',
            86400,
            '',
            'Y',
            '00:30:00'
        );

        // Overdue check agent: daily at 12:00 MSK
        \CAgent::AddAgent(
            '\\Tretyakovka\\Booking\\Agent\\OverdueAgent::run();',
            $this->MODULE_ID,
            'Y',
            86400,
            '',
            'Y',
            '12:00:00'
        );
    }

    public function UnInstallAgents(): void
    {
        \CAgent::RemoveModuleAgents($this->MODULE_ID);
    }

    public function InstallMailEvents(): void
    {
        // Mail event types are registered in lib/mail/event/
        // Called here during module install
        foreach (['t01event', 't02event', 't03event'] as $event) {
            $file = __DIR__ . '/../lib/mail/event/' . $event . '.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }
    }
}
