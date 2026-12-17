<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Agent;

use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
use RuntimeException;

final class BookingAgent
{
    private const MODULE_ID = 'enplus.booking';

    public static function schedule(int $bookingId): void
    {
        date_default_timezone_set('Europe/Moscow');

        $timeout = (int)Option::get(self::MODULE_ID, 'limit_form_timeout');
        if ($timeout < 1) {
            throw new RuntimeException('INVALID_FORM_TIMEOUT_CONFIGURATION');
        }

        $result = \CAgent::AddAgent(
            self::agentName($bookingId),
            self::MODULE_ID,
            'N',
            $timeout,
            '',
            'Y'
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

        $booking = BookingTable::getById($bookingId)->fetch();
        if (is_array($booking) && BookingStatus::from((string)$booking['STATUS']) === BookingStatus::New) {
            $service = ServiceLocator::getInstance()->get(BookingService::class);
            if (!$service instanceof BookingService) {
                throw new RuntimeException('BookingService is not registered');
            }
            $service->cancel($bookingId);
        }

        return '';
    }

    private static function agentName(int $bookingId): string
    {
        return '\\Beta\\Enplus\\Booking\\Agent\\BookingAgent::resetExpired(' . $bookingId . ');';
    }
}
