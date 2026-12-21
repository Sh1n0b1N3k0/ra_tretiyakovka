<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Mail;

use Bitrix\Main\Config\Option;

final class MailSettings
{
    private const MODULE_ID = 'enplus.booking';

    public static function siteId(): string
    {
        return self::option('mail_site_id', 's1');
    }

    public static function languageId(): string
    {
        return self::option('mail_language_id', 'ru');
    }

    private static function option(string $name, string $fallback): string
    {
        $value = trim((string)Option::get(self::MODULE_ID, $name, $fallback));
        if ($value === '' || preg_match('/[\s,]/', $value) === 1) {
            return $fallback;
        }

        return $value;
    }
}
