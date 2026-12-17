<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Dto\BookingDto;
use Beta\Enplus\Booking\Dto\ValidationResult;
use Beta\Enplus\Booking\Service\AvailabilityService;
use Beta\Enplus\Booking\Service\ValidationService;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
use DateTimeImmutable;
use DateTimeZone;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\insertStock;

class FixedValidationService extends ValidationService
{
    public function __construct(private DateTimeImmutable $currentTime)
    {
    }

    protected function now(): DateTimeImmutable
    {
        return $this->currentTime;
    }
}

function validationService(string $now): FixedValidationService
{
    return new FixedValidationService(
        new DateTimeImmutable($now, new DateTimeZone('Europe/Moscow'))
    );
}

function bookingDto(string $dateFrom, string $dateTo, int $quantity = 1): BookingDto
{
    return new BookingDto(
        dateFrom: $dateFrom,
        dateTo: $dateTo,
        cardQty: $quantity,
        userId: 10,
        ownerId: 10
    );
}

function runValidationUnitTests(): int
{
    $tests = [
        'TC-1901 allows 15:30 and 15:59:59 MSK regardless of client UTC+5' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-21', 6, 0, 6);
            date_default_timezone_set('Asia/Yekaterinburg');

            $result = validationService('2026-12-21 15:30:00')->validate(
                bookingDto('2026-12-21', '2026-12-21', 6)
            );
            assertTrue($result->isValid());
            assertSame('Europe/Moscow', date_default_timezone_get());
            assertSame([], $result->errors);
            assertSame('2026-12-22', $result->returnDate->format('Y-m-d'));
            assertSame('2026-12-22', $result->toArray()['return_date']);

            $boundary = validationService('2026-12-21 15:59:59')->validate(
                bookingDto('2026-12-21', '2026-12-21')
            );
            assertTrue($boundary->isValid());
        },
        'TC-0401 and TC-1902 block 16:00:00 and 16:05 MSK regardless of client UTC+2' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-21', 6, 0, 6);
            date_default_timezone_set('Europe/Berlin');

            foreach (['2026-12-21 16:00:00', '2026-12-21 16:05:00'] as $now) {
                $result = validationService($now)->validate(bookingDto('2026-12-21', '2026-12-21'));
                assertTrue(!$result->isValid());
                assertSame(['VALIDATION_V01'], $result->getErrorCodes());
                assertSame(
                    'Бронирование на текущий день доступно до 16:00 мск',
                    $result->errors[0]['message']
                );
                assertSame('Europe/Moscow', date_default_timezone_get());
            }
        },
        'V-02 reports Saturday and Sunday boundaries without duplicates' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-19', 5, 0, 5);
            insertStock($pdo, '2026-12-20', 5, 0, 5);

            $result = validationService('2026-12-17 12:00:00')->validate(
                bookingDto('2026-12-19', '2026-12-20')
            );

            assertTrue(!$result->isValid());
            assertSame(['VALIDATION_V02'], $result->getErrorCodes());
            assertSame(['2026-12-19', '2026-12-20'], $result->errors[0]['dates']);
            assertSame('2026-12-21', $result->returnDate->format('Y-m-d'));
        },
        'TC-0402 V-03 identifies every date where AVAILABLE is below qty' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-21', 5, 0, 5);
            insertStock($pdo, '2026-12-22', 5, 3, 2);
            insertStock($pdo, '2026-12-23', 5, 0, 5);

            $result = validationService('2026-12-17 12:00:00')->validate(
                bookingDto('2026-12-21', '2026-12-23', 5)
            );

            assertTrue(!$result->isValid());
            assertSame(['VALIDATION_V03'], $result->getErrorCodes());
            assertSame(['2026-12-22'], $result->errors[0]['dates']);
            assertSame(2, $result->errors[0]['shortages'][0]['available']);
            assertSame(5, $result->errors[0]['shortages'][0]['requested']);
        },
        'TC-0403 V-04 returns a warning with dates but does not block booking' => static function (): void {
            $pdo = createSqliteConnection();
            foreach (['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24'] as $date) {
                insertStock($pdo, $date, 5, 0, 5);
            }
            insertClosedDate($pdo, '2026-12-23');

            $result = validationService('2026-12-17 12:00:00')->validate(
                bookingDto('2026-12-21', '2026-12-24')
            );

            assertTrue($result->isValid());
            assertSame([], $result->errors);
            assertSame('V04_CLOSED_DATE_IN_RANGE', $result->warnings[0]['code']);
            assertSame(['2026-12-23'], $result->warnings[0]['dates']);
            assertSame('2026-12-25', $result->returnDate->format('Y-m-d'));
        },
        'Option enforces maximum quantity and the T+N horizon' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-21', 10, 0, 10);

            $quantity = validationService('2026-12-17 12:00:00')->validate(
                bookingDto('2026-12-21', '2026-12-21', 7)
            );
            assertSame(['INVALID_QTY'], $quantity->getErrorCodes());

            $horizon = validationService('2026-12-17 12:00:00')->validate(
                bookingDto('2026-12-21', '2026-12-25')
            );
            assertTrue(in_array('DATE_OUT_OF_HORIZON', $horizon->getErrorCodes(), true));
            assertSame('2026-12-24', $horizon->errors[0]['max_date']);

            Option::set('enplus.booking', 'limit_horizon_days', 3);
            assertTrue(in_array('DATE_OUT_OF_HORIZON', validationService('2026-12-17 12:00:00')->validate(
                bookingDto('2026-12-21', '2026-12-21')
            )->getErrorCodes(), true));
        },
        'C-01/C-02 and C-03 return the next workday without mutating input' => static function (): void {
            createSqliteConnection();
            $service = validationService('2026-12-17 12:00:00');
            $friday = new DateTimeImmutable('2026-12-18 15:00:00');

            assertSame('2026-12-18', $service->calcReturnDate('2026-12-17')->format('Y-m-d'));
            assertSame('2026-12-21', $service->calcReturnDate($friday)->format('Y-m-d'));
            assertSame('2026-12-18 15:00:00', $friday->format('Y-m-d H:i:s'));
        },
        'multi-day return calculation skips consecutive closed dates and weekends' => static function (): void {
            $pdo = createSqliteConnection();
            insertClosedDate($pdo, '2026-12-24');
            insertClosedDate($pdo, '2026-12-25');

            $returnDate = validationService('2026-12-17 12:00:00')->calcReturnDate('2026-12-23');
            assertSame('2026-12-28', $returnDate->format('Y-m-d'));
            assertSame('Europe/Moscow', $returnDate->getTimezone()->getName());
        },
        'multiple independent blocking reasons are returned together' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-19', 3, 0, 3);

            $result = validationService('2026-12-19 16:05:00')->validate(
                bookingDto('2026-12-19', '2026-12-19', 5)
            );

            assertSame(['VALIDATION_V01', 'VALIDATION_V02', 'VALIDATION_V03'], $result->getErrorCodes());
            assertSame('2026-12-21', $result->returnDate->format('Y-m-d'));
        },
        'BookingDto rejects malformed dates and reversed ranges' => static function (): void {
            createSqliteConnection();
            expectException(
                static fn(): BookingDto => bookingDto('2026-02-30', '2026-03-01'),
                \InvalidArgumentException::class
            );
            expectException(
                static fn(): BookingDto => bookingDto('2026-12-22', '2026-12-21'),
                \InvalidArgumentException::class
            );
        },
        'ServiceLocator and Availability share the same return-date rule' => static function (): void {
            $pdo = createSqliteConnection();
            insertClosedDate($pdo, '2026-12-21');
            $locator = ServiceLocator::getInstance();
            $service = $locator->get(ValidationService::class);

            assertTrue($service instanceof ValidationService);
            assertTrue($service === $locator->get(ValidationService::class));
            $availability = new AvailabilityService();
            assertSame('2026-12-22', $availability->getReturnDatePreview('2026-12-18'));
            assertSame('2026-12-22', $service->calcReturnDate('2026-12-18')->format('Y-m-d'));
            assertTrue($service->validate(bookingDto('2026-12-22', '2026-12-22')) instanceof ValidationResult);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Validation unit: {$name}\n";
    }

    return count($tests);
}
