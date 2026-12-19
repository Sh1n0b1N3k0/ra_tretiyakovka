<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Controller\AdminController;
use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Diag\Debug;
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

function unissueAdminController(int $userId): AdminController
{
    $controller = new AdminController();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function createUnissueFixture(PDO $pdo, int $userId = 10, int $quantity = 4, bool $issue = true): int
{
    foreach (['2026-12-17', '2026-12-18'] as $date) {
        insertStock($pdo, $date, 10, 0, 10);
    }

    $service = ServiceLocator::getInstance()->get(BookingService::class);
    $bookingId = $service->create([
        'USER_ID' => $userId,
        'OWNER_ID' => $userId,
        'DATE_FROM' => '2026-12-17',
        'DATE_TO' => '2026-12-18',
        'RETURN_DATE' => '2026-12-21',
        'CARD_QTY' => $quantity,
    ]);
    if ($issue) {
        $service->issue($bookingId);
    }

    return $bookingId;
}

function unissueState(PDO $pdo, int $bookingId): array
{
    return [
        'booking' => $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch(),
        'stock' => $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll(),
    ];
}

function runBookingUnissueUnitTests(): int
{
    $tests = [
        'TC-1101 R2 returns issued to new, clears ISSUED_AT and preserves every other field and stock byte' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [920001 => true];
            $bookingId = createUnissueFixture($pdo);
            $before = unissueState($pdo, $bookingId);
            Debug::$records = [];

            $response = unissueAdminController(920001)->unissueAction($bookingId);

            assertSame($bookingId, $response['bookingId']);
            assertSame(BookingStatus::New->value, $response['status']);
            $after = unissueState($pdo, $bookingId);
            assertSame(BookingStatus::New->value, $after['booking']['STATUS']);
            assertTrue($after['booking']['ISSUED_AT'] === null);
            foreach (['USER_ID', 'OWNER_ID', 'DATE_FROM', 'DATE_TO', 'RETURN_DATE', 'CARD_QTY', 'RESERVED_DATES'] as $field) {
                assertSame($before['booking'][$field], $after['booking'][$field], $field);
            }
            assertSame($before['stock'], $after['stock']);
            assertSame([], Debug::$records);
            foreach ($after['stock'] as $stock) {
                assertSame(10, (int)$stock['TOTAL']);
                assertSame(4, (int)$stock['RESERVED']);
                assertSame(6, (int)$stock['AVAILABLE']);
            }
            assertTrue(!$pdo->inTransaction());
        },
        'TC-1102 and every non-issued status return WRONG_STATUS without side effects' => static function (): void {
            foreach ([BookingStatus::New, BookingStatus::Cancelled, BookingStatus::Closed] as $status) {
                $pdo = createSqliteConnection();
                UserModel::$administrators = [100 => true];
                $bookingId = createUnissueFixture($pdo, 10, 2, false);
                $service = ServiceLocator::getInstance()->get(BookingService::class);
                if ($status === BookingStatus::Cancelled) {
                    $service->cancel($bookingId);
                } elseif ($status === BookingStatus::Closed) {
                    $service->issue($bookingId);
                    $service->close($bookingId);
                }
                $before = unissueState($pdo, $bookingId);

                $exception = expectException(
                    static fn(): array => unissueAdminController(100)->unissueAction($bookingId),
                    \DomainException::class
                );

                assertSame('WRONG_STATUS', $exception->getMessage());
                assertSame($before, unissueState($pdo, $bookingId));
            }
        },
        'R1 receives 403 and admin.unissue AccessLog with no booking or stock changes' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [100 => true, 200 => false];
            $bookingId = createUnissueFixture($pdo);
            $before = unissueState($pdo, $bookingId);
            $_SERVER['REMOTE_ADDR'] = '192.0.2.122';
            $_SERVER['HTTP_USER_AGENT'] = 'BookingUnissueTest/1.0';

            $exception = expectException(
                static fn(): array => unissueAdminController(200)->unissueAction($bookingId),
                AccessDeniedException::class
            );

            assertSame(403, $exception->getCode());
            assertSame(403, Context::getCurrent()->getResponse()->status);
            $log = $pdo->query('SELECT * FROM b_enplus_access_log')->fetch();
            assertSame(200, (int)$log['USER_ID']);
            assertSame('admin.unissue', $log['ENDPOINT']);
            assertSame('192.0.2.122', $log['IP']);
            assertSame($before, unissueState($pdo, $bookingId));
        },
        'failed unissue update rolls back status and ISSUED_AT while stock remains untouched' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [100 => true];
            $bookingId = createUnissueFixture($pdo);
            $before = unissueState($pdo, $bookingId);
            $pdo->exec(
                "CREATE TRIGGER fail_unissue_status BEFORE UPDATE ON b_enplus_booking
                 WHEN OLD.STATUS = 'issued' AND NEW.STATUS = 'new'
                 BEGIN SELECT RAISE(FAIL, 'forced unissue failure'); END"
            );

            expectException(
                static fn(): array => unissueAdminController(100)->unissueAction($bookingId),
                PDOException::class
            );

            assertSame($before, unissueState($pdo, $bookingId));
            assertTrue(!$pdo->inTransaction());
        },
        'production unissue route and R2 AJAX prefilters are registered' => static function (): void {
            $routes = new RoutingConfigurator();
            require dirname(__DIR__, 2) . '/local/modules/enplus.booking/routes.php';

            $route = $routes->namedRoutes['enplus.booking.booking.unissue'] ?? null;
            assertTrue($route !== null);
            assertSame('POST', $route->method);
            assertSame('/booking/api/v1/booking/{id}/unissue', $route->uri);
            assertSame('\d+', $route->conditions['id']);
            assertSame([AdminController::class, 'unissue'], $route->controllerTarget());

            $filters = (new AdminController())->configureActions()['unissue']['prefilters'];
            assertSame(4, count($filters));
            assertTrue($filters[1] instanceof Authentication);
            assertTrue($filters[2] instanceof HttpMethod);
            assertSame(['POST'], $filters[2]->methods);
            assertTrue($filters[3] instanceof Csrf);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking unissue unit: {$name}\n";
    }

    return count($tests);
}
