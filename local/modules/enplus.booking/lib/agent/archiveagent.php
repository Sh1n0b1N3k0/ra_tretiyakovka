<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Agent;

use Beta\Enplus\Booking\Service\OrmDate;

use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;

final class ArchiveAgent
{
    public static function run(?DateTimeInterface $now = null): void
    {
        date_default_timezone_set('Europe/Moscow');

        $archiveDays = (int)Option::get('enplus.booking', 'archive_days', 7);
        if ($archiveDays < 0) {
            throw new RuntimeException('INVALID_ARCHIVE_DAYS_CONFIGURATION');
        }

        $today = DateTimeImmutable::createFromInterface($now ?? new DateTimeImmutable('now'))
            ->setTimezone(new DateTimeZone('Europe/Moscow'))
            ->setTime(0, 0);
        $threshold = $today->modify("-{$archiveDays} days")->format('Y-m-d');
        $bookings = BookingTable::getList([
            'select' => ['ID'],
            'filter' => [
                '=STATUS' => 'new',
                '<DATE_TO' => OrmDate::date($threshold),
            ],
            'order' => ['ID' => 'ASC'],
        ]);
        $service = ServiceLocator::getInstance()->get(BookingService::class);
        if (!$service instanceof BookingService) {
            throw new RuntimeException('BookingService is not registered');
        }

        while (($booking = $bookings->fetch()) !== false) {
            $service->archive((int)$booking['ID']);
        }
    }
}
