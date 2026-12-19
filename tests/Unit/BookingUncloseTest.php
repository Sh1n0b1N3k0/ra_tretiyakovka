<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Controller\AdminController;
use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Exception\InsufficientCardsException;
use Beta\Enplus\Booking\Model\BookingTable;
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
use function Enplus\Tests\insertStock;

function uncloseAdminController(int $userId): AdminController
{
    $controller = new AdminController();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function createClosedUncloseFixture(PDO $pdo): int
{
    $bookingId = seedIssuedCloseFixture($pdo);
    ServiceLocator::getInstance()->get(BookingService::class)->close($bookingId);

    return $bookingId;
}

function createNonClosedUncloseFixture(PDO $pdo, BookingStatus $status, int $quantity = 2): int
{
    $dates = ['2026-12-17', '2026-12-18'];
    foreach ($dates as $date) {
        insertStock($pdo, $date, 10, 0, 10);
    }
    $result = BookingTable::add([
        'USER_ID' => 10,
        'OWNER_ID' => 10,
        'DATE_FROM' => $dates[0],
        'DATE_TO' => $dates[1],
        'RETURN_DATE' => '2026-12-21',
        'CARD_QTY' => $quantity,
        'STATUS' => $status->value,
        'RESERVED_DATES' => json_encode($dates, JSON_THROW_ON_ERROR),
    ]);
    assertTrue($result->isSuccess());

    return $result->getId();
}

function uncloseState(PDO $pdo, int $bookingId): array
{
    return [
        'booking' => $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch(),
        'stock' => $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll(),
    ];
}

function runBookingUncloseUnitTests(): int
{
    $tests = [
        'TC-1301 closed returns to issued, restores each date once and repeat cannot double reserve' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [940001 => true];
            $bookingId = createClosedUncloseFixture($pdo);
            $before = uncloseState($pdo, $bookingId);

            $response = uncloseAdminController(940001)->uncloseAction($bookingId);

            assertSame($bookingId, $response['bookingId']);
            assertSame(BookingStatus::Issued->value, $response['status']);
            $after = uncloseState($pdo, $bookingId);
            assertSame(BookingStatus::Issued->value, $after['booking']['STATUS']);
            assertTrue($after['booking']['RETURNED_AT'] === null);
            foreach (['USER_ID', 'OWNER_ID', 'DATE_FROM', 'DATE_TO', 'RETURN_DATE', 'CARD_QTY', 'ISSUED_AT', 'RESERVED_DATES'] as $field) {
                assertSame($before['booking'][$field], $after['booking'][$field], $field);
            }
            foreach ($after['stock'] as $stock) {
                assertSame(10, (int)$stock['TOTAL']);
                assertSame(4, (int)$stock['RESERVED']);
                assertSame(6, (int)$stock['AVAILABLE']);
            }

            $exception = expectException(
                static fn(): array => uncloseAdminController(940001)->uncloseAction($bookingId),
                \DomainException::class
            );
            assertSame('WRONG_STATUS', $exception->getMessage());
            assertSame($after, uncloseState($pdo, $bookingId));
        },
        'TC-1302 cancelled returns OPERATION_NOT_ALLOWED and new returns WRONG_STATUS without changes' => static function (): void {
            foreach ([BookingStatus::Cancelled, BookingStatus::New] as $status) {
                $pdo = createSqliteConnection();
                UserModel::$administrators = [100 => true];
                $bookingId = createNonClosedUncloseFixture($pdo, $status);
                $before = uncloseState($pdo, $bookingId);

                $exception = expectException(
                    static fn(): array => uncloseAdminController(100)->uncloseAction($bookingId),
                    \DomainException::class
                );

                assertSame(
                    $status === BookingStatus::Cancelled ? 'OPERATION_NOT_ALLOWED' : 'WRONG_STATUS',
                    $exception->getMessage()
                );
                assertSame($before, uncloseState($pdo, $bookingId));
            }
        },
        'R1 receives 403 and admin.unclose AccessLog without booking or stock changes' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [100 => true, 200 => false];
            $bookingId = createClosedUncloseFixture($pdo);
            $before = uncloseState($pdo, $bookingId);
            $_SERVER['REMOTE_ADDR'] = '192.0.2.124';
            $_SERVER['HTTP_USER_AGENT'] = 'BookingUncloseTest/1.0';

            $exception = expectException(
                static fn(): array => uncloseAdminController(200)->uncloseAction($bookingId),
                AccessDeniedException::class
            );

            assertSame(403, $exception->getCode());
            assertSame(403, Context::getCurrent()->getResponse()->status);
            $log = $pdo->query('SELECT * FROM b_enplus_access_log')->fetch();
            assertSame(200, (int)$log['USER_ID']);
            assertSame('admin.unclose', $log['ENDPOINT']);
            assertSame('192.0.2.124', $log['IP']);
            assertSame($before, uncloseState($pdo, $bookingId));
        },
        'insufficient second date prevents every update, negative stock and status change' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [100 => true];
            $bookingId = createClosedUncloseFixture($pdo);
            $pdo->exec("UPDATE b_enplus_card_stock SET RESERVED = 7, AVAILABLE = 3 WHERE STOCK_DATE = '2026-12-18'");
            $before = uncloseState($pdo, $bookingId);

            $exception = expectException(
                static fn(): array => uncloseAdminController(100)->uncloseAction($bookingId),
                InsufficientCardsException::class
            );

            assertSame('2026-12-18', $exception->stockDate);
            assertSame(3, $exception->available);
            assertSame(4, $exception->requested);
            assertSame($before, uncloseState($pdo, $bookingId));
            assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE < 0')->fetchColumn());
        },
        'status update failure rolls back all restored stock dates and RETURNED_AT' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [100 => true];
            $bookingId = createClosedUncloseFixture($pdo);
            $before = uncloseState($pdo, $bookingId);
            $pdo->exec(
                "CREATE TRIGGER fail_unclose_status BEFORE UPDATE ON b_enplus_booking
                 WHEN OLD.STATUS = 'closed' AND NEW.STATUS = 'issued'
                 BEGIN SELECT RAISE(ABORT, 'forced unclose failure'); END"
            );

            expectException(
                static fn(): array => uncloseAdminController(100)->uncloseAction($bookingId),
                PDOException::class
            );

            assertSame($before, uncloseState($pdo, $bookingId));
            assertTrue(!$pdo->inTransaction());
        },
        'production unclose route and R2 AJAX prefilters are registered' => static function (): void {
            $routes = new RoutingConfigurator();
            require dirname(__DIR__, 2) . '/local/modules/enplus.booking/routes.php';

            $route = $routes->namedRoutes['enplus.booking.booking.unclose'] ?? null;
            assertTrue($route !== null);
            assertSame('POST', $route->method);
            assertSame('/booking/api/v1/booking/{id}/unclose', $route->uri);
            assertSame('\d+', $route->conditions['id']);
            assertSame([AdminController::class, 'unclose'], $route->controllerTarget());

            $filters = (new AdminController())->configureActions()['unclose']['prefilters'];
            assertSame(4, count($filters));
            assertTrue($filters[1] instanceof Authentication);
            assertTrue($filters[2] instanceof HttpMethod);
            assertSame(['POST'], $filters[2]->methods);
            assertTrue($filters[3] instanceof Csrf);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking unclose unit: {$name}\n";
    }

    return count($tests);
}
