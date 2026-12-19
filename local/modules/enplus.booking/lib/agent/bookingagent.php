<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Agent;

use Bitrix\Main\Config\Option;
use RuntimeException;

final class BookingAgent
{
    private const MODULE_ID = 'enplus.booking';

    public static function schedule(int $bookingId): void
    {
        date_default_timezone_set('Europe/Moscow');

        if (Option::get(self::MODULE_ID, 'use_cagent_scheduler', 'Y') === 'N') {
            return;
        }

        $timeout = (int)Option::get(self::MODULE_ID, 'limit_form_timeout');
        if ($timeout < 1) {
            throw new RuntimeException('INVALID_FORM_TIMEOUT_CONFIGURATION');
        }

        $nextExec = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Moscow')))
            ->modify('+' . $timeout . ' seconds')
            ->format('d.m.Y H:i:s');

        $result = \CAgent::AddAgent(
            self::agentName($bookingId),
            self::MODULE_ID,
            'N',
            $timeout,
            '',
            'Y',
            $nextExec,
            100,
            false,
            false
        );
        if ($result === false) {
            throw new RuntimeException('BOOKING_AGENT_REGISTRATION_FAILED');
        }
    }

    public static function remove(int $bookingId): void
    {
        \CAgent::RemoveAgent(self::agentName($bookingId), self::MODULE_ID);
    }

    public static function resetExpired(int $bookingId): string
    {
        date_default_timezone_set('Europe/Moscow');
        self::remove($bookingId);

        return '';
    }

    private static function agentName(int $bookingId): string
    {
        return '\\Beta\\Enplus\\Booking\\Agent\\BookingAgent::resetExpired(' . $bookingId . ');';
    }
}
