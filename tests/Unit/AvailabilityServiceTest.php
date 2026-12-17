<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Controller\AdminController;
use Beta\Enplus\Booking\Controller\AvailabilityController;
use Beta\Enplus\Booking\Controller\BookingController;
use Beta\Enplus\Booking\Service\AvailabilityService;
use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Routing\RoutingConfigurator;
use DateTimeImmutable;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\insertStock;

class FixedAvailabilityService extends AvailabilityService
{
    public function __construct(private DateTimeImmutable $currentTime)
    {
    }

    protected function now(): DateTimeImmutable
    {
        return $this->currentTime;
    }
}

function availabilityService(string $now = '2026-12-17 12:00:00'): FixedAvailabilityService
{
    return new FixedAvailabilityService(new DateTimeImmutable($now));
}

function availabilityController(int $userId): AvailabilityController
{
    $controller = new AvailabilityController();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function runAvailabilityUnitTests(): int
{
    $tests = [
        'matrix contains every date through the configured inclusive T+7 horizon' => static function (): void {
            $pdo = createSqliteConnection();
            $current = new DateTimeImmutable('2026-12-21');
            for ($day = 0; $day < 8; $day++) {
                insertStock($pdo, $current->format('Y-m-d'), 10, 2, 8);
                $current = $current->modify('+1 day');
            }

            $matrix = availabilityService()->getMatrix(2, '2026-12-21');

            assertSame(8, count($matrix));
            assertSame('2026-12-21', $matrix[0]['date']);
            assertSame('2026-12-28', $matrix[7]['date']);
            assertSame('Пн', $matrix[0]['weekday']);
            assertSame(8, $matrix[0]['available']);
            assertSame(AvailabilityService::AVAILABLE, $matrix[0]['status']);
            assertSame(AvailabilityService::CLOSED, $matrix[5]['status']);
            assertSame('V02', $matrix[5]['reason']);
            assertSame(0, $matrix[5]['available']);
        },
        'C-06 and TC-0302 distinguish AVAILABLE=6 from AVAILABLE=5 for qty=6' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-21', 6, 0, 6);
            insertStock($pdo, '2026-12-22', 5, 0, 5);

            $matrix = availabilityService()->getMatrix(6, '2026-12-21');
            assertSame(AvailabilityService::AVAILABLE, $matrix[0]['status']);
            assertSame(AvailabilityService::INSUFFICIENT, $matrix[1]['status']);
            assertSame('V03', $matrix[1]['reason']);
            assertSame(5, $matrix[1]['available']);

            $recalculated = availabilityService()->getMatrix(2, '2026-12-21');
            assertSame(AvailabilityService::AVAILABLE, $recalculated[0]['status']);
            assertSame(AvailabilityService::AVAILABLE, $recalculated[1]['status']);
        },
        'TC-0202 closed dates and missing stock return zero with reasons' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-21', 10, 0, 10);
            insertStock($pdo, '2026-12-23', 10, 0, 10);
            insertClosedDate($pdo, '2026-12-23');

            $matrix = availabilityService()->getMatrix(1, '2026-12-21');

            assertSame(AvailabilityService::INSUFFICIENT, $matrix[1]['status']);
            assertSame(0, $matrix[1]['available']);
            assertSame('V03', $matrix[1]['reason']);
            assertSame(AvailabilityService::CLOSED, $matrix[2]['status']);
            assertSame(0, $matrix[2]['available']);
            assertSame('V04', $matrix[2]['reason']);
        },
        'V-01 uses the configured deadline and server time in Europe/Moscow' => static function (): void {
            $pdo = createSqliteConnection();
            Option::set('enplus.booking', 'limit_horizon_days', 0);
            insertStock($pdo, '2026-12-21', 10, 1, 9);

            $blocked = availabilityService('2026-12-21 16:05:00')->getMatrix(1, '2026-12-21');
            assertSame('Europe/Moscow', date_default_timezone_get());
            assertSame(AvailabilityService::BLOCKED_V01, $blocked[0]['status']);
            assertSame('V01', $blocked[0]['reason']);
            assertSame(9, $blocked[0]['available']);

            $allowed = availabilityService('2026-12-21 15:30:00')->getMatrix(1, '2026-12-21');
            assertSame(AvailabilityService::AVAILABLE, $allowed[0]['status']);
        },
        'horizon and maximum quantity are read from Option and invalid input throws' => static function (): void {
            $pdo = createSqliteConnection();
            Option::set('enplus.booking', 'limit_horizon_days', 2);
            insertStock($pdo, '2026-12-21', 10, 0, 10);

            assertSame(3, count(availabilityService()->getMatrix(1, '2026-12-21')));
            expectException(
                static fn(): array => availabilityService()->getMatrix(7, '2026-12-21'),
                \InvalidArgumentException::class
            );
            expectException(
                static fn(): array => availabilityService()->getMatrix(0, '2026-12-21'),
                \InvalidArgumentException::class
            );
            expectException(
                static fn(): array => availabilityService()->getMatrix(1, '2026-02-30'),
                \InvalidArgumentException::class
            );
        },
        'TC-0201 BookingService create and cancel are immediately visible in the matrix' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-21', 10, 3, 7);
            $bookingService = ServiceLocator::getInstance()->get(BookingService::class);
            $bookingId = $bookingService->create([
                'USER_ID' => 10,
                'OWNER_ID' => 10,
                'DATE_FROM' => '2026-12-21',
                'DATE_TO' => '2026-12-21',
                'RETURN_DATE' => '2026-12-22',
                'CARD_QTY' => 2,
            ]);

            $afterCreate = availabilityService()->getMatrix(1, '2026-12-21');
            assertSame(5, $afterCreate[0]['available']);

            $bookingService->cancel($bookingId);
            $afterCancel = availabilityService()->getMatrix(1, '2026-12-21');
            assertSame(7, $afterCancel[0]['available']);
        },
        'AJAX returns matrix for R1/R2 and logs anonymous 403' => static function (): void {
            $pdo = createSqliteConnection();
            insertStock($pdo, '2026-12-21', 6, 0, 6);

            $response = availabilityController(10)->getAction(6, '2026-12-21');
            assertSame(6, $response['dates'][0]['available']);
            assertSame(AvailabilityService::AVAILABLE, $response['dates'][0]['status']);
            assertSame('2026-12-22', $response['return_date_preview']);
            assertSame(8, count(availabilityController(100)->getAction(6, '2026-12-21')['dates']));
            assertSame(2, count(availabilityController(10)->configureActions()['get']['prefilters']));

            $exception = expectException(
                static fn(): array => availabilityController(0)->getAction(1, '2026-12-21'),
                AccessDeniedException::class
            );
            assertSame(403, $exception->getCode());
            assertSame(403, Context::getCurrent()->getResponse()->status);
            $log = $pdo->query('SELECT * FROM b_enplus_access_log')->fetch();
            assertSame('availability.get', $log['ENDPOINT']);
        },
        'return preview skips weekends and consecutive closed dates' => static function (): void {
            $pdo = createSqliteConnection();
            insertClosedDate($pdo, '2026-12-21');
            insertClosedDate($pdo, '2026-12-22');

            $preview = availabilityService()->getReturnDatePreview('2026-12-18');
            assertSame('2026-12-23', $preview);
        },
        'I-12 registers GET availability route with the project route name' => static function (): void {
            createSqliteConnection();
            $routes = new RoutingConfigurator();
            $register = require dirname(__DIR__, 2) . '/local/routes/web.php';
            $register($routes);

            $route = $routes->namedRoutes['enplus.booking.availability.get'] ?? null;
            assertTrue($route !== null, 'Availability route is missing');
            assertSame('GET', $route->method);
            assertSame('/booking/api/v1/availability', $route->uri);
            assertSame(AvailabilityController::class, $route->controller[0]);
            assertSame('get', $route->controller[1]);

            $bookingRoute = $routes->namedRoutes['enplus.booking.booking.create'] ?? null;
            assertTrue($bookingRoute !== null, 'Booking create route is missing');
            assertSame('POST', $bookingRoute->method);
            assertSame('/booking/api/v1/booking', $bookingRoute->uri);
            assertSame(BookingController::class, $bookingRoute->controller[0]);
            assertSame('create', $bookingRoute->controller[1]);

            $issueRoute = $routes->namedRoutes['enplus.booking.booking.issue'] ?? null;
            assertTrue($issueRoute !== null, 'Booking issue route is missing');
            assertSame('POST', $issueRoute->method);
            assertSame('/booking/api/v1/booking/{id}/issue', $issueRoute->uri);
            assertSame(AdminController::class, $issueRoute->controller[0]);
            assertSame('issue', $issueRoute->controller[1]);
            assertSame('\d+', $issueRoute->conditions['id']);

            $closeRoute = $routes->namedRoutes['enplus.booking.booking.close'] ?? null;
            assertTrue($closeRoute !== null, 'Booking close route is missing');
            assertSame('POST', $closeRoute->method);
            assertSame('/booking/api/v1/booking/{id}/close', $closeRoute->uri);
            assertSame(AdminController::class, $closeRoute->controller[0]);
            assertSame('close', $closeRoute->controller[1]);
            assertSame('\d+', $closeRoute->conditions['id']);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Availability unit: {$name}\n";
    }

    return count($tests);
}
