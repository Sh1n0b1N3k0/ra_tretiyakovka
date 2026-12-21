<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Mail;

use RuntimeException;

final class MailTemplateInstaller
{
    private const DEFINITIONS = ['t01event', 't02event', 't03event', 'testevent'];

    public static function install(): void
    {
        $siteId = MailSettings::siteId();
        $languageId = MailSettings::languageId();
        foreach (self::DEFINITIONS as $definitionName) {
            $definition = require __DIR__ . '/event/' . $definitionName . '.php';
            self::installType($definition, $languageId);
            self::installTemplate($definition, $siteId);
        }
    }

    private static function installType(array $definition, string $languageId): void
    {
        $type = new \CEventType();
        $existing = $type->GetList([
            'EVENT_NAME' => $definition['EVENT_NAME'],
            'LID' => $languageId,
        ])->Fetch();
        if (is_array($existing)) {
            return;
        }

        $result = $type->Add([
            'LID' => $languageId,
            'EVENT_NAME' => $definition['EVENT_NAME'],
            'NAME' => $definition['NAME'],
            'DESCRIPTION' => $definition['DESCRIPTION'],
            'SORT' => 100,
        ]);
        if ($result === false) {
            throw new RuntimeException('MAIL_EVENT_TYPE_REGISTRATION_FAILED: ' . $definition['EVENT_NAME']);
        }
    }

    private static function installTemplate(array $definition, string $siteId): void
    {
        $fields = [
            'ACTIVE' => 'Y',
            'EVENT_NAME' => $definition['EVENT_NAME'],
            'LID' => [$siteId],
            'EMAIL_FROM' => '#DEFAULT_EMAIL_FROM#',
            'EMAIL_TO' => $definition['EMAIL_TO'] ?? '#EMAIL#',
            'BCC' => '',
            'SUBJECT' => $definition['SUBJECT'],
            'BODY_TYPE' => 'html',
            'MESSAGE' => $definition['MESSAGE'],
        ];
        $message = new \CEventMessage();
        $existing = $message->GetList('id', 'asc', [
            'EVENT_NAME' => $definition['EVENT_NAME'],
            'SITE_ID' => $siteId,
        ])->Fetch();
        if (is_array($existing)) {
            $result = $message->Update((int)$existing['ID'], $fields);
        } else {
            $result = $message->Add($fields);
        }
        if ($result === false) {
            throw new RuntimeException('MAIL_TEMPLATE_REGISTRATION_FAILED: ' . $definition['EVENT_NAME']);
        }
    }
}
