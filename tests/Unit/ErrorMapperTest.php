<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Controller\BookingController;
use Beta\Enplus\Booking\Controller\ErrorMapper;
use Beta\Enplus\Booking\Dto\ValidationResult;
use Beta\Enplus\Booking\Exception\BookingValidationException;
use Beta\Enplus\Booking\Exception\InsufficientCardsException;
use Beta\Enplus\Booking\Import\UnsupportedCalendarFormatException;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Error;
use DateTimeImmutable;
use DomainException;
use RuntimeException;

use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\insertStock;

/** Контроллер, который «выбрасывает» исключение так, как это делает ядро в Controller::run(). */
function errorController(): BookingController
{
    $controller = new BookingController();
    $controller->setCurrentUser(new CurrentUser(950001));

    return $controller;
}

/** @return list<array{code: int|string, message: string, customData: mixed}> */
function controllerErrors(\Throwable $exception): array
{
    $controller = errorController();
    $controller->processExceptionForTest($exception);

    return array_map(
        static fn(Error $error): array => [
            'code' => $error->getCode(),
            'message' => $error->getMessage(),
            'customData' => $error->getCustomData(),
        ],
        $controller->getErrors()
    );
}

function runErrorMapperUnitTests(): int
{
    $tests = [
        'TC-0406: all validation reasons are returned as separate coded errors with details' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-19', 3, 0, 3);
            // 19.12.2026 — суббота, 16:00 МСК, запрошено 5 карт при остатке 3.
            $result = validationService('2026-12-19 16:00:00')->validate(bookingDto('2026-12-19', '2026-12-19', 5));
            assertTrue(!$result->isValid());

            $errors = controllerErrors(new BookingValidationException($result));

            assertSame(['VALIDATION_V01', 'VALIDATION_V02', 'VALIDATION_V03'], array_column($errors, 'code'));
            assertSame('Бронирование на текущий день доступно до 16:00 мск', $errors[0]['message']);
            assertSame(null, $errors[0]['customData']);
            assertSame(['dates' => ['2026-12-19']], $errors[1]['customData']);
            assertSame(['2026-12-19'], $errors[2]['customData']['dates']);
            assertSame(3, (int)$errors[2]['customData']['shortages'][0]['available']);
        },
        'DATE_OUT_OF_HORIZON carries max_date in customData' => static function (): void {
            $result = new ValidationResult(
                [['code' => 'DATE_OUT_OF_HORIZON', 'message' => 'Дата окончания бронирования превышает T+7', 'max_date' => '2026-12-23']],
                [],
                new DateTimeImmutable('2026-12-24')
            );

            $errors = ErrorMapper::map(new BookingValidationException($result));

            assertSame('DATE_OUT_OF_HORIZON', $errors[0]['code']);
            assertSame(['max_date' => '2026-12-23'], $errors[0]['customData']);
        },
        'INSUFFICIENT_CARDS race error exposes date, available and requested' => static function (): void {
            $errors = controllerErrors(new InsufficientCardsException('2026-12-17', 0, 6));

            assertSame(1, count($errors));
            assertSame('INSUFFICIENT_CARDS', $errors[0]['code']);
            assertSame(['date' => '2026-12-17', 'available' => 0, 'requested' => 6], $errors[0]['customData']);
        },
        'ACCESS_DENIED keeps a stable code' => static function (): void {
            $errors = controllerErrors(new AccessDeniedException('Access denied'));

            assertSame([['code' => 'ACCESS_DENIED', 'message' => 'Access denied', 'customData' => null]], $errors);
        },
        'code-like DomainException messages become codes, the tail becomes detail' => static function (): void {
            assertSame('WRONG_STATUS', controllerErrors(new DomainException('WRONG_STATUS'))[0]['code']);
            assertSame('BOOKING_LIMIT_EXCEEDED', controllerErrors(new DomainException('BOOKING_LIMIT_EXCEEDED'))[0]['code']);

            $notFound = controllerErrors(new RuntimeException('BOOKING_NOT_FOUND: 15'));
            assertSame('BOOKING_NOT_FOUND', $notFound[0]['code']);
            assertSame('BOOKING_NOT_FOUND: 15', $notFound[0]['message']);
            assertSame(['detail' => '15'], $notFound[0]['customData']);
        },
        'TC-2002: unsupported calendar file has a machine code and the UI message' => static function (): void {
            $errors = controllerErrors(new UnsupportedCalendarFormatException());

            assertSame('UNSUPPORTED_CALENDAR_FORMAT', $errors[0]['code']);
            assertSame('Неподдерживаемый формат файла. Допустимы: XML, JSON, iCal', $errors[0]['message']);
        },
        'foreign exceptions fall back to the kernel default error' => static function (): void {
            assertSame(null, ErrorMapper::map(new RuntimeException('Something broke')));

            $errors = controllerErrors(new RuntimeException('Something broke', 7));
            assertSame([['code' => 7, 'message' => 'Something broke', 'customData' => null]], $errors);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK ErrorMapper unit: {$name}\n";
    }

    return count($tests);
}
