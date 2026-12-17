<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Agent;

use Beta\Enplus\Booking\Model\BookingTable;
use Bitrix\Main\Diag\Debug;
use Bitrix\Main\Mail\Event;
use Bitrix\Main\UserTable;
use DateTimeImmutable;
use DateTimeInterface;
use RuntimeException;
use Throwable;

final class NotificationAgent
{
    private const MODULE_ID = 'enplus.booking';
    private const LOG_CHANNEL = 'enplus_booking_errors';

    public static function register(): void
    {
        date_default_timezone_set('Europe/Moscow');

        $result = \CAgent::AddAgent(
            self::agentName(),
            self::MODULE_ID,
            'Y',
            86400,
            '',
            'Y',
            '00:30:00'
        );

        if ($result === false) {
            throw new RuntimeException('NOTIFICATION_AGENT_REGISTRATION_FAILED');
        }
    }

    public static function run(): string
    {
        date_default_timezone_set('Europe/Moscow');

        $today = date('Y-m-d');
        $bookings = BookingTable::getList([
            'filter' => ['=STATUS' => ['new', 'issued']],
            'select' => [
                'ID',
                'USER_ID',
                'OWNER_ID',
                'DATE_FROM',
                'DATE_TO',
                'RETURN_DATE',
                'CARD_QTY',
                'STATUS',
            ],
        ]);

        while (($booking = $bookings->fetch()) !== false) {
            try {
                self::processBooking($booking, $today);
            } catch (Throwable $exception) {
                Debug::log(
                    sprintf(
                        'Notification failed for booking #%d: %s',
                        (int)($booking['ID'] ?? 0),
                        $exception->getMessage()
                    ),
                    self::LOG_CHANNEL
                );
            }
        }

        return self::agentName();
    }

    private static function processBooking(array $booking, string $today): void
    {
        date_default_timezone_set('Europe/Moscow');

        $sendT01 = self::isDate($booking['DATE_FROM'], $today);
        $sendT02 = self::isDate($booking['RETURN_DATE'], $today);

        if (!$sendT01 && !$sendT02) {
            return;
        }

        $owner = UserTable::getById((int)$booking['OWNER_ID'])->fetch();

        if (!is_array($owner)) {
            throw new RuntimeException('Notification recipient not found');
        }

        if ($sendT01) {
            self::send('ENPLUS_T01', $booking, $owner);
        }

        if ($sendT02) {
            self::send('ENPLUS_T02', $booking, $owner);
        }
    }

    private static function send(string $eventName, array $booking, array $owner): void
    {
        date_default_timezone_set('Europe/Moscow');

        $email = trim((string)($owner['EMAIL'] ?? ''));

        if ($email === '') {
            throw new RuntimeException('Notification recipient email is empty');
        }

        $ownerName = trim((string)($owner['NAME'] ?? '') . ' ' . (string)($owner['LAST_NAME'] ?? ''));
        $result = Event::send([
            'EVENT_NAME' => $eventName,
            'LID' => defined('SITE_ID') ? SITE_ID : 's1',
            'C_FIELDS' => [
                'EMAIL' => $email,
                'USER_EMAIL' => $email,
                'USER_NAME' => $ownerName,
                'BOOKING_ID' => (int)$booking['ID'],
                'DATE_FROM' => self::formatDate($booking['DATE_FROM']),
                'DATE_TO' => self::formatDate($booking['DATE_TO']),
                'RETURN_DATE' => self::formatDate($booking['RETURN_DATE']),
                'CARD_QTY' => (int)$booking['CARD_QTY'],
            ],
        ]);

        if (is_object($result) && method_exists($result, 'isSuccess') && !$result->isSuccess()) {
            throw new RuntimeException('Notification event was not accepted');
        }
    }

    private static function isDate(mixed $value, string $expected): bool
    {
        date_default_timezone_set('Europe/Moscow');

        return self::formatDate($value) === $expected;
    }

    private static function formatDate(mixed $value): string
    {
        date_default_timezone_set('Europe/Moscow');

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_object($value) && method_exists($value, 'format')) {
            return $value->format('Y-m-d');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$value);

        if ($date === false) {
            throw new RuntimeException('Invalid booking notification date');
        }

        return $date->format('Y-m-d');
    }

    private static function agentName(): string
    {
        return '\\Beta\\Enplus\\Booking\\Agent\\NotificationAgent::run();';
    }
}
