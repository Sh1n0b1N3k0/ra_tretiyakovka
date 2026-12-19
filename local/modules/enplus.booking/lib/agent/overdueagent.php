<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Agent;

use Beta\Enplus\Booking\Service\OrmDate;

use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\ValidationService;
use Bitrix\Main\DI\ServiceLocator;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;

final class OverdueAgent
{
    private const MODULE_ID = 'enplus.booking';
    private const START_TIME = '12:00:00';

    public static function register(): void
    {
        date_default_timezone_set('Europe/Moscow');

        if (\Bitrix\Main\Config\Option::get(self::MODULE_ID, 'use_cagent_scheduler', 'Y') === 'N') {
            return;
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Moscow'));
        $next = $now->setTime(12, 0, 0);
        if ($next <= $now) {
            $next = $next->modify('+1 day');
        }

        $result = \CAgent::AddAgent(
            self::agentName(),
            self::MODULE_ID,
            'Y',
            86400,
            '',
            'Y',
            $next->format('d.m.Y H:i:s'),
            100,
            false,
            false
        );
        if ($result === false) {
            throw new RuntimeException('OVERDUE_AGENT_REGISTRATION_FAILED');
        }
    }

    public static function run(?DateTimeInterface $now = null): string
    {
        date_default_timezone_set('Europe/Moscow');

        $current = DateTimeImmutable::createFromInterface($now ?? new DateTimeImmutable('now'))
            ->setTimezone(new DateTimeZone('Europe/Moscow'));
        if ($current->format('H:i:s') < self::START_TIME) {
            return self::agentName();
        }

        $today = $current->setTime(0, 0);
        $bookings = BookingTable::getList([
            'select' => ['ID', 'RETURN_DATE', 'IS_OVERDUE', 'NOTIF_T03_DATE', 'NOTIF_T03_SCHEDULED_DATE'],
            'filter' => [
                '=STATUS' => 'issued',
                '=IS_OVERDUE' => 'N',
                '<RETURN_DATE' => OrmDate::date($today),
            ],
            'order' => ['ID' => 'ASC'],
        ]);

        $nextWorkday = null;
        while (($booking = $bookings->fetch()) !== false) {
            $fields = ['IS_OVERDUE' => 'Y'];
            if (!self::hasNotificationDate($booking['NOTIF_T03_SCHEDULED_DATE'] ?? null)
                && !self::hasNotificationDate($booking['NOTIF_T03_DATE'] ?? null)
            ) {
                if ($nextWorkday === null) {
                    $validationService = ServiceLocator::getInstance()->get(ValidationService::class);
                    if (!$validationService instanceof ValidationService) {
                        throw new RuntimeException('ValidationService is not registered');
                    }
                    $nextWorkday = $validationService->calcReturnDate($today)->format('Y-m-d');
                }
                $fields['NOTIF_T03_SCHEDULED_DATE'] = OrmDate::date($nextWorkday);
            }

            $result = BookingTable::update((int)$booking['ID'], $fields);
            if (!$result->isSuccess()) {
                throw new RuntimeException(implode('; ', $result->getErrorMessages()));
            }
        }

        ArchiveAgent::run($current);

        return self::agentName();
    }

    private static function hasNotificationDate(mixed $value): bool
    {
        if ($value === null) {
            return false;
        }
        if ($value instanceof DateTimeInterface || (is_object($value) && method_exists($value, 'format'))) {
            return true;
        }

        return trim((string)$value) !== '';
    }

    private static function agentName(): string
    {
        return '\\Beta\\Enplus\\Booking\\Agent\\OverdueAgent::run();';
    }
}
