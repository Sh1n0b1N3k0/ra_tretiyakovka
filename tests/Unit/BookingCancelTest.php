<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Agent\BookingAgent;
use Beta\Enplus\Booking\Controller\BookingController;
use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Routing\RoutingConfigurator;
use PDO;
use PDOException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\fetchStock;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\insertStock;

function cancelBookingController(int $userId): BookingController
{
    $controller = new BookingController();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function createCancelFixture(PDO $pdo, int $userId, array $dates, int $quantity, int $total = 10): int
{
    foreach ($dates as $date) {
        insertStock($pdo, $date, $total, 0, $total);
    }

    $data = [
        'USER_ID' => $userId,
        'OWNER_ID' => $userId,
        'DATE_FROM' => $dates[0],
        'DATE_TO' => $dates[count($dates) - 1],
        'RETURN_DATE' => '2026-12-29',
        'CARD_QTY' => $quantity,
    ];
    $bookingId = ServiceLocator::getInstance()->get(BookingService::class)->create($data);
    BookingAgent::schedule($bookingId);

    return $bookingId;
}

function assertCancelStock(PDO $pdo, array $dates, int $total, int $reserved): void
{
    foreach ($dates as $date) {
        $stock = fetchStock($pdo, $date);
        assertSame($total, (int)$stock['TOTAL']);
        assertSame($reserved, (int)$stock['RESERVED']);
        assertSame($total - $reserved, (int)$stock['AVAILABLE']);
        assertSame(
            (int)$stock['TOTAL'] - (int)$stock['RESERVED'],
            (int)$stock['AVAILABLE']
        );
    }
}

function runBookingCancelUnitTests(): int
{
    $tests = [
        'TC-0701/0703 owner cancels every date once, preserves closed date and removes TTL agent' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [];
            $dates = ['2026-12-21', '2026-12-22', '2026-12-23'];
            insertClosedDate($pdo, '2026-12-22');
            $bookingId = createCancelFixture($pdo, 907031, $dates, 6);
            assertCancelStock($pdo, $dates, 10, 6);
            assertSame(1, count(\CAgent::$agents));

            $response = cancelBookingController(907031)->cancelAction($bookingId);

            assertSame($bookingId, $response['bookingId']);
            assertSame(BookingStatus::Cancelled->value, $response['status']);
            $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
            assertSame(BookingStatus::Cancelled->value, $booking['STATUS']);
            assertSame('2026-12-21', $booking['DATE_FROM']);
            assertSame('2026-12-23', $booking['DATE_TO']);
            assertSame(6, (int)$booking['CARD_QTY']);
            assertCancelStock($pdo, $dates, 10, 0);
            assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_closed_date')->fetchColumn());
            assertSame([], \CAgent::$agents);
            assertTrue(!$pdo->inTransaction());

            $beforeRepeat = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            $exception = expectException(
                static fn(): array => cancelBookingController(907031)->cancelAction($bookingId),
                \DomainException::class
            );
            assertSame('WRONG_STATUS', $exception->getMessage());
            assertSame($beforeRepeat, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
            assertCancelStock($pdo, $dates, 10, 0);
        },
        'R1 cancelling another users booking gets 403, AccessLog and no stock or agent changes' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [100 => true, 200 => false];
            $dates = ['2026-12-20', '2026-12-21'];
            $bookingId = createCancelFixture($pdo, 10, $dates, 2);
            $_SERVER['REMOTE_ADDR'] = '192.0.2.113';
            $_SERVER['HTTP_USER_AGENT'] = 'BookingCancelTest/1.0';

            $exception = expectException(
                static fn(): array => cancelBookingController(200)->cancelAction($bookingId),
                AccessDeniedException::class
            );

            assertSame(403, $exception->getCode());
            assertSame(403, Context::getCurrent()->getResponse()->status);
            $log = $pdo->query('SELECT * FROM b_enplus_access_log')->fetch();
            assertSame(200, (int)$log['USER_ID']);
            assertSame('booking.cancel', $log['ENDPOINT']);
            assertSame('192.0.2.113', $log['IP']);
            assertSame(BookingStatus::New->value, $pdo->query(
                'SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId
            )->fetchColumn());
            assertCancelStock($pdo, $dates, 10, 2);
            assertSame(1, count(\CAgent::$agents));
        },
        'R2 booking_cancel permission allows cancelling another users new booking' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [100 => true, 200 => false];
            $dates = ['2026-12-20'];
            $bookingId = createCancelFixture($pdo, 10, $dates, 3);

            $response = cancelBookingController(100)->cancelAction($bookingId);

            assertSame(BookingStatus::Cancelled->value, $response['status']);
            assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_access_log')->fetchColumn());
            assertCancelStock($pdo, $dates, 10, 0);
            assertSame([], \CAgent::$agents);
        },
        'TC-0702 issued booking returns WRONG_STATUS without releasing stock' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [];
            $dates = ['2026-12-21', '2026-12-22'];
            $bookingId = createCancelFixture($pdo, 907021, $dates, 2, 8);
            ServiceLocator::getInstance()->get(BookingService::class)->issue($bookingId);

            $exception = expectException(
                static fn(): array => cancelBookingController(907021)->cancelAction($bookingId),
                \DomainException::class
            );

            assertSame('WRONG_STATUS', $exception->getMessage());
            assertSame(BookingStatus::Issued->value, $pdo->query(
                'SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId
            )->fetchColumn());
            assertCancelStock($pdo, $dates, 8, 2);
        },
        'status update failure rolls back earlier stock releases and keeps the TTL agent' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [];
            $dates = ['2026-12-20', '2026-12-21', '2026-12-22'];
            $bookingId = createCancelFixture($pdo, 10, $dates, 3);
            $before = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
            $pdo->exec(
                "CREATE TRIGGER fail_cancel_status BEFORE UPDATE ON b_enplus_booking
                 WHEN NEW.STATUS = 'cancelled'
                 BEGIN SELECT RAISE(FAIL, 'forced status failure'); END"
            );

            expectException(
                static fn(): array => cancelBookingController(10)->cancelAction($bookingId),
                PDOException::class
            );

            assertSame($before, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
            assertSame(BookingStatus::New->value, $pdo->query(
                'SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId
            )->fetchColumn());
            assertCancelStock($pdo, $dates, 10, 3);
            assertSame(1, count(\CAgent::$agents));
            assertTrue(!$pdo->inTransaction());
        },
        'production POST cancel route and AJAX prefilters are registered' => static function (): void {
            $routes = new RoutingConfigurator();
            require dirname(__DIR__, 2) . '/local/modules/enplus.booking/routes.php';

            $route = $routes->namedRoutes['enplus.booking.booking.cancel'] ?? null;
            assertTrue($route !== null);
            assertSame('POST', $route->method);
            assertSame('/booking/api/v1/booking/{id}/cancel', $route->uri);
            assertSame('\d+', $route->conditions['id']);
            assertSame([BookingController::class, 'cancel'], $route->controllerTarget());

            $filters = (new BookingController())->configureActions()['cancel']['prefilters'];
            assertSame(4, count($filters));
            assertTrue($filters[1] instanceof Authentication);
            assertTrue($filters[2] instanceof HttpMethod);
            assertSame(['POST'], $filters[2]->methods);
            assertTrue($filters[3] instanceof Csrf);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking cancel unit: {$name}\n";
    }

    return count($tests);
}
