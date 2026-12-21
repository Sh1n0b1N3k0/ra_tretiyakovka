<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Agent;

use Beta\Enplus\Booking\Service\OrmDate;
use Beta\Enplus\Booking\Mail\MailSettings;

use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\NsiService;
use Beta\Enplus\Booking\Service\ReservationService;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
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

        if (Option::get(self::MODULE_ID, 'use_cagent_scheduler', 'Y') === 'N') {
            return;
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Moscow'));
        $next = $now->setTime(0, 30, 0);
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
            throw new RuntimeException('NOTIFICATION_AGENT_REGISTRATION_FAILED');
        }
    }

    public static function run(?DateTimeInterface $now = null): string
    {
        date_default_timezone_set('Europe/Moscow');

        $today = DateTimeImmutable::createFromInterface($now ?? new DateTimeImmutable('now'))
            ->setTimezone(new \DateTimeZone('Europe/Moscow'))
            ->format('Y-m-d');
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
                'IS_OVERDUE',
                'NOTIF_T01_DATE',
                'NOTIF_T02_DATE',
                'NOTIF_T03_DATE',
                'NOTIF_T03_SCHEDULED_DATE',
            ],
            'order' => ['ID' => 'ASC'],
        ]);

        while (($booking = $bookings->fetch()) !== false) {
            foreach (self::dueEvents($booking, $today) as $eventName) {
                try {
                    self::processNotification((int)$booking['ID'], $eventName, $today);
                } catch (Throwable $exception) {
                    Debug::writeToFile(
                        sprintf(
                            'Notification %s failed for booking #%d: %s',
                            $eventName,
                            (int)$booking['ID'],
                            $exception->getMessage()
                        ),
                        self::LOG_CHANNEL
                    );
                }
            }
        }

        return self::agentName();
    }

    private static function processNotification(int $bookingId, string $eventName, string $today): void
    {
        date_default_timezone_set('Europe/Moscow');

        $connection = Application::getConnection();
        $transactionActive = false;
        try {
            $connection->startTransaction();
            $transactionActive = true;
            $reservationService = ServiceLocator::getInstance()->get(ReservationService::class);
            if (!$reservationService instanceof ReservationService) {
                throw new RuntimeException('ReservationService is not registered');
            }
            $booking = $reservationService->lockNotificationBooking($bookingId);
            $marker = self::markerField($eventName);
            if (!in_array($eventName, self::dueEvents($booking, $today), true)
                || self::isSameDate($booking[$marker] ?? null, $today)
            ) {
                $connection->commitTransaction();
                $transactionActive = false;

                return;
            }

            $owner = UserTable::getById((int)$booking['OWNER_ID'])->fetch();
            if (!is_array($owner)) {
                throw new RuntimeException('Notification recipient not found');
            }
            $sentFields = self::send($eventName, $booking, $owner);

            $result = BookingTable::update($bookingId, [$marker => OrmDate::date($today)]);
            if (!$result->isSuccess()) {
                throw new RuntimeException(implode('; ', $result->getErrorMessages()));
            }
            $connection->commitTransaction();
            $transactionActive = false;
            self::sendCopies($eventName, $sentFields);
        } catch (Throwable $exception) {
            if ($transactionActive) {
                $connection->rollbackTransaction();
            }

            throw $exception;
        }
    }

    private static function dueEvents(array $booking, string $today): array
    {
        if (!in_array($booking['STATUS'] ?? null, ['new', 'issued'], true)) {
            return [];
        }

        $events = [];
        if (self::isSameDate($booking['DATE_FROM'] ?? null, $today)) {
            $events[] = 'ENPLUS_T01';
        }
        if (self::isSameDate($booking['RETURN_DATE'] ?? null, $today)) {
            $events[] = 'ENPLUS_T02';
        }
        if (($booking['STATUS'] ?? null) === 'issued'
            && ($booking['IS_OVERDUE'] ?? 'N') === 'Y'
            && self::isSameDate($booking['NOTIF_T03_SCHEDULED_DATE'] ?? null, $today)
        ) {
            $events[] = 'ENPLUS_T03';
        }

        return $events;
    }

    private static function markerField(string $eventName): string
    {
        return match ($eventName) {
            'ENPLUS_T01' => 'NOTIF_T01_DATE',
            'ENPLUS_T02' => 'NOTIF_T02_DATE',
            'ENPLUS_T03' => 'NOTIF_T03_DATE',
            default => throw new RuntimeException('Unknown notification event: ' . $eventName),
        };
    }

    private static function send(string $eventName, array $booking, array $owner): array
    {
        date_default_timezone_set('Europe/Moscow');

        $email = trim((string)($owner['EMAIL'] ?? ''));

        if ($email === '') {
            throw new RuntimeException('Notification recipient email is empty');
        }

        $ownerName = trim((string)($owner['NAME'] ?? '') . ' ' . (string)($owner['LAST_NAME'] ?? ''));
        $backupEmail = trim((string)Option::get(self::MODULE_ID, 'backup_email', ''));
        $contactEmail = trim((string)Option::get(self::MODULE_ID, 'contact_email', ''));
        if ($contactEmail === '') {
            $contactEmail = $backupEmail;
        }
        $contactName = trim((string)Option::get(self::MODULE_ID, 'contact_name', ''));
        $issueLocation = trim((string)Option::get(self::MODULE_ID, 'issue_location', ''));
        $returnLocation = trim((string)Option::get(self::MODULE_ID, 'return_location', ''));
        if ($returnLocation === '') {
            $returnLocation = $issueLocation;
        }
        $notConfigured = '[не указано в настройках модуля]';
        $issueWindowStart = (string)Option::get(self::MODULE_ID, 'issue_window_start', '14:00');
        $issueWindowEnd = (string)Option::get(self::MODULE_ID, 'issue_window_end', '18:00');
        $returnDeadlineHour = (int)Option::get(self::MODULE_ID, 'return_deadline_hour', 12);
        $overdueDate = $eventName === 'ENPLUS_T03' && !empty($booking['NOTIF_T03_SCHEDULED_DATE'])
            ? $booking['NOTIF_T03_SCHEDULED_DATE']
            : $booking['RETURN_DATE'];
        $fields = [
            'EMAIL' => $email,
            'USER_EMAIL' => $email,
            'USER_NAME' => $ownerName,
            'BOOKING_ID' => (int)$booking['ID'],
            'DATE_FROM' => self::formatTemplateDate($booking['DATE_FROM']),
            'DATE_TO' => self::formatTemplateDate($booking['DATE_TO']),
            'RETURN_DATE' => self::formatTemplateDate($booking['RETURN_DATE']),
            'OVERDUE_DATE' => self::formatTemplateDate($overdueDate),
            'CARD_QTY' => (int)$booking['CARD_QTY'],
            'ISSUE_LOCATION' => $issueLocation !== '' ? $issueLocation : $notConfigured,
            'RETURN_LOCATION' => $returnLocation !== '' ? $returnLocation : $notConfigured,
            'ISSUE_WINDOW' => $issueWindowStart . '–' . $issueWindowEnd,
            'RETURN_DEADLINE' => sprintf('до %02d:00', $returnDeadlineHour),
            'CONTACT_NAME' => $contactName !== '' ? $contactName : $notConfigured,
            'CONTACT_EMAIL' => $contactEmail,
            'BACKUP_EMAIL' => $backupEmail,
            'ADMIN_EMAIL' => $backupEmail,
        ];
        $result = Event::send([
            'EVENT_NAME' => $eventName,
            'LID' => MailSettings::siteId(),
            'LANGUAGE_ID' => MailSettings::languageId(),
            'C_FIELDS' => $fields,
        ]);

        if ($result === false
            || (is_object($result) && method_exists($result, 'isSuccess') && !$result->isSuccess())
        ) {
            throw new RuntimeException('Notification event was not accepted');
        }

        return $fields;
    }

    private static function sendCopies(string $eventName, array $fields): void
    {
        try {
            $nsiService = ServiceLocator::getInstance()->get(NsiService::class);
            if (!$nsiService instanceof NsiService) {
                throw new RuntimeException('NsiService is not registered');
            }
            $emails = $nsiService->getVkEmails();
        } catch (Throwable $exception) {
            Debug::writeToFile(
                sprintf(
                    'Notification copies %s failed for booking #%d: %s',
                    $eventName,
                    (int)($fields['BOOKING_ID'] ?? 0),
                    $exception->getMessage()
                ),
                self::LOG_CHANNEL
            );

            return;
        }

        foreach ($emails as $email) {
            try {
                $copyFields = $fields;
                $copyFields['EMAIL'] = $email;
                $copyFields['USER_EMAIL'] = $email;
                $result = Event::send([
                    'EVENT_NAME' => $eventName,
                    'LID' => MailSettings::siteId(),
            'LANGUAGE_ID' => MailSettings::languageId(),
                    'C_FIELDS' => $copyFields,
                ]);
                if ($result === false
                    || (is_object($result) && method_exists($result, 'isSuccess') && !$result->isSuccess())
                ) {
                    throw new RuntimeException('Notification copy was not accepted');
                }
            } catch (Throwable $exception) {
                Debug::writeToFile(
                    sprintf(
                        'Notification copy %s failed for booking #%d to %s: %s',
                        $eventName,
                        (int)($fields['BOOKING_ID'] ?? 0),
                        $email,
                        $exception->getMessage()
                    ),
                    self::LOG_CHANNEL
                );
            }
        }
    }

    private static function isSameDate(mixed $value, string $expected): bool
    {
        date_default_timezone_set('Europe/Moscow');

        if ($value === null || $value === '') {
            return false;
        }

        return self::formatDate($value) === $expected;
    }

    private static function formatDate(mixed $value): string
    {
        date_default_timezone_set('Europe/Moscow');

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new \DateTimeZone('Europe/Moscow'))
                ->format('Y-m-d');
        }

        if (is_object($value) && method_exists($value, 'format')) {
            return $value->format('Y-m-d');
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            (string)$value,
            new \DateTimeZone('Europe/Moscow')
        );
        $errors = DateTimeImmutable::getLastErrors();

        if ($date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== (string)$value
        ) {
            throw new RuntimeException('Invalid booking notification date');
        }

        return $date->format('Y-m-d');
    }

    private static function formatTemplateDate(mixed $value): string
    {
        date_default_timezone_set('Europe/Moscow');

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            self::formatDate($value),
            new \DateTimeZone('Europe/Moscow')
        );
        if ($date === false) {
            throw new RuntimeException('Invalid booking notification date');
        }

        $months = [
            1 => 'января',
            'февраля',
            'марта',
            'апреля',
            'мая',
            'июня',
            'июля',
            'августа',
            'сентября',
            'октября',
            'ноября',
            'декабря',
        ];
        $days = [
            1 => 'понедельник',
            'вторник',
            'среда',
            'четверг',
            'пятница',
            'суббота',
            'воскресенье',
        ];

        return sprintf(
            '%d %s %s (%s)',
            (int)$date->format('j'),
            $months[(int)$date->format('n')],
            $date->format('Y'),
            $days[(int)$date->format('N')]
        );
    }

    private static function agentName(): string
    {
        return '\\Beta\\Enplus\\Booking\\Agent\\NotificationAgent::run();';
    }
}
