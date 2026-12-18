<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Agent\BookingAgent;
use Beta\Enplus\Booking\Controller\BookingController;
use Beta\Enplus\Booking\Exception\BookingValidationException;
use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\CurrentUser;
use DateTimeImmutable;
use DateTimeZone;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\fetchStock;
use function Enplus\Tests\insertStock;

function nextBookingDate(): string
{
    $date = new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow'));
    $date = $date->modify('+1 day');
    while ((int)$date->format('N') >= 6) {
        $date = $date->modify('+1 day');
    }

    return $date->format('Y-m-d');
}

function bookingController(int $userId): BookingController
{
    $controller = new BookingController();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function createThroughController(int $userId, string $date, int $quantity = 1, int $ownerId = 0): array
{
    return bookingController($userId)->createAction($date, $date, $quantity, $ownerId);
}

function runBookingCreateUnitTests(): int
{
    $tests = [
        'POST action returns contract and registers the configured agent' => static function (): void {
            $pdo = createSqliteConnection();
            $date = nextBookingDate();
            insertStock($pdo, $date, 5, 0, 5);
            Option::set('enplus.booking', 'limit_form_timeout', 900);

            $response = createThroughController(10, $date, 2);

            assertSame('new', $response['status']);
            assertSame([$date], $response['reservedDates']);
            assertTrue(preg_match('/^\d{4}-\d{2}-\d{2}$/', $response['returnDate']) === 1);
            assertTrue($response['bookingId'] > 0);
            $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $response['bookingId'])->fetch();
            assertSame('new', $booking['STATUS']);
            assertSame($response['returnDate'], $booking['RETURN_DATE']);
            assertSame(2, (int)$booking['CARD_QTY']);
            $stock = fetchStock($pdo, $date);
            assertSame(2, (int)$stock['RESERVED']);
            assertSame(3, (int)$stock['AVAILABLE']);
            assertSame(1, count(\CAgent::$agents));
            assertSame(900, reset(\CAgent::$agents)['interval']);
        },
        'active booking is rejected and cancelled booking is inactive' => static function (): void {
            $pdo = createSqliteConnection();
            $date = nextBookingDate();
            insertStock($pdo, $date, 5, 0, 5);
            $created = createThroughController(10, $date);

            $exception = expectException(
                static fn(): array => createThroughController(10, $date),
                \DomainException::class
            );
            assertSame('BOOKING_LIMIT_EXCEEDED', $exception->getMessage());
            assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_booking')->fetchColumn());

            ServiceLocator::getInstance()->get(BookingService::class)->cancel($created['bookingId']);
            assertSame([], \CAgent::$agents);
            $second = createThroughController(10, $date);
            assertSame(2, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_booking')->fetchColumn());
            assertSame(1, count(\CAgent::$agents));
            assertTrue($second['bookingId'] > $created['bookingId']);
        },
        'DATE_OUT_OF_HORIZON and validation shortages create no booking or agent' => static function (): void {
            $pdo = createSqliteConnection();
            $date = nextBookingDate();
            insertStock($pdo, $date, 1, 0, 1);
            $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow'));
            $outside = $today->modify('+8 days')->format('Y-m-d');

            $horizon = expectException(
                static fn(): array => createThroughController(10, $outside),
                BookingValidationException::class
            );
            assertSame('DATE_OUT_OF_HORIZON', $horizon->getMessage());
            $shortage = expectException(
                static fn(): array => createThroughController(10, $date, 2),
                BookingValidationException::class
            );
            assertSame('VALIDATION_V03', $shortage->getMessage());
            assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_booking')->fetchColumn());
            assertSame([], \CAgent::$agents);
        },
        'agent is removed on issue, cancel and expiry without cancelling a confirmed booking' => static function (): void {
            $pdo = createSqliteConnection();
            $date = nextBookingDate();
            insertStock($pdo, $date, 10, 0, 10);
            $service = ServiceLocator::getInstance()->get(BookingService::class);

            $issued = createThroughController(10, $date);
            $service->issue($issued['bookingId']);
            assertSame([], \CAgent::$agents);
            assertSame('issued', $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $issued['bookingId'])
                ->fetch()['STATUS']);

            $cancelled = createThroughController(11, $date);
            $service->cancel($cancelled['bookingId']);
            assertSame([], \CAgent::$agents);

            $expired = createThroughController(12, $date);
            assertSame('', BookingAgent::resetExpired($expired['bookingId']));
            assertSame([], \CAgent::$agents);
            $expiredStatus = $pdo->query(
                'SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $expired['bookingId']
            )->fetch()['STATUS'];
            assertSame('new', $expiredStatus);
            assertSame(8, (int)fetchStock($pdo, $date)['AVAILABLE']);
            assertSame(2, (int)fetchStock($pdo, $date)['RESERVED']);
        },
        'R1 cannot create for another owner but R2 can' => static function (): void {
            $pdo = createSqliteConnection();
            $date = nextBookingDate();
            insertStock($pdo, $date, 5, 0, 5);
            UserModel::$administrators = [100 => true, 200 => false];

            expectException(
                static fn(): array => createThroughController(200, $date, 1, 10),
                AccessDeniedException::class
            );
            $created = createThroughController(100, $date, 1, 10);
            $owner = $pdo->query('SELECT OWNER_ID FROM b_enplus_booking WHERE ID = ' . $created['bookingId'])
                ->fetchColumn();
            assertSame(10, (int)$owner);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking create unit: {$name}\n";
    }

    return count($tests);
}
