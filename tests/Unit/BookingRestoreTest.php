<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\AdminAccessController;
use Beta\Enplus\Booking\Controller\AdminController;
use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Application;
use Bitrix\Main\Context;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Routing\RoutingConfigurator;
use Bitrix\Main\Type\DateTime;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\insertStock;

final class RestoreHookProbe extends BookingService
{
    public array $restored = [];

    protected function onRestored(int $bookingId, array $booking): void
    {
        $this->restored = [
            'bookingId' => $bookingId,
            'booking' => $booking,
            'transactionActive' => Application::getConnection()->getPdo()->inTransaction(),
        ];
    }
}

function restoreAdminController(int $userId): AdminController
{
    $controller = new AdminController();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function restoreBookingFixture(
    PDO $pdo,
    BookingStatus $status = BookingStatus::Archived,
    array $dates = ['2026-12-01', '2026-12-02']
): int {
    $returnDate = (new DateTimeImmutable($dates[count($dates) - 1], new DateTimeZone('Europe/Moscow')))
        ->modify('+1 day')
        ->format('Y-m-d');
    $result = BookingTable::add([
        'USER_ID' => 31,
        'OWNER_ID' => 47,
        'DATE_FROM' => $dates[0],
        'DATE_TO' => $dates[count($dates) - 1],
        'RETURN_DATE' => $returnDate,
        'CARD_QTY' => 3,
        'STATUS' => $status->value,
        'ISSUED_AT' => new DateTime('2026-11-20 10:11:12'),
        'RETURNED_AT' => new DateTime('2026-11-21 13:14:15'),
        'CREATED_AT' => new DateTime('2026-11-19 08:09:10'),
        'UPDATED_AT' => new DateTime('2026-11-21 14:15:16'),
        'IS_OVERDUE' => 'Y',
        'NOTIF_T01_DATE' => $dates[0],
        'NOTIF_T02_DATE' => $dates[count($dates) - 1],
        'NOTIF_T03_DATE' => $returnDate,
        'RESERVED_DATES' => json_encode($dates, JSON_THROW_ON_ERROR),
    ]);
    assertTrue($result->isSuccess());

    return $result->getId();
}

function seedRestoreStock(PDO $pdo, array $dates): void
{
    foreach ($dates as $date) {
        insertStock($pdo, $date, 10, 0, 10);
    }
    $pdo->exec("UPDATE b_enplus_card_stock SET UPDATED_AT = '2026-11-21 14:15:16'");
}

function restoreState(PDO $pdo, int $bookingId): array
{
    return [
        'booking' => $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch(),
        'stock' => $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll(),
    ];
}

function assertOnlyRestoreStatusChanged(array $before, array $after, bool $allowAutoUpdatedAt = false): void
{
    $expectedBooking = $before['booking'];
    $expectedBooking['STATUS'] = BookingStatus::New->value;
    if ($allowAutoUpdatedAt) {
        assertTrue(isset($after['booking']['UPDATED_AT']));
        $expectedBooking['UPDATED_AT'] = $after['booking']['UPDATED_AT'];
    }
    assertSame($expectedBooking, $after['booking']);
    assertSame($before['stock'], $after['stock']);
}

function runBookingRestoreUnitTests(): int
{
    $tests = [
        'R2 restores past archived booking, changes only STATUS and repeat is side-effect free' => static function (): void {
            $pdo = createSqliteConnection();
            $dates = ['2026-12-01', '2026-12-02'];
            seedRestoreStock($pdo, $dates);
            $bookingId = restoreBookingFixture($pdo, BookingStatus::Archived, $dates);
            UserModel::$administrators = [100 => true];
            \CAgent::AddAgent('existing_agent', 'enplus.booking', 'N', 3600);
            $agentsBefore = \CAgent::$agents;
            $before = restoreState($pdo, $bookingId);

            $response = restoreAdminController(100)->restoreAction($bookingId);

            assertSame(['bookingId' => $bookingId, 'status' => 'new'], $response);
            $after = restoreState($pdo, $bookingId);
            assertOnlyRestoreStatusChanged($before, $after);
            assertSame($agentsBefore, \CAgent::$agents);
            assertSame('Europe/Moscow', date_default_timezone_get());

            $exception = expectException(
                static fn(): array => restoreAdminController(100)->restoreAction($bookingId),
                \DomainException::class
            );
            assertSame('WRONG_STATUS', $exception->getMessage());
            assertSame($after, restoreState($pdo, $bookingId));
            assertSame($agentsBefore, \CAgent::$agents);
        },
        'future archived booking returns to new without creating a reserve' => static function (): void {
            $pdo = createSqliteConnection();
            $dates = ['2027-02-10', '2027-02-11'];
            seedRestoreStock($pdo, $dates);
            $bookingId = restoreBookingFixture($pdo, BookingStatus::Archived, $dates);
            UserModel::$administrators = [100 => true];
            $before = restoreState($pdo, $bookingId);

            restoreAdminController(100)->restoreAction($bookingId);

            $after = restoreState($pdo, $bookingId);
            assertOnlyRestoreStatusChanged($before, $after);
            foreach ($after['stock'] as $stock) {
                assertSame(0, (int)$stock['RESERVED']);
                assertSame(10, (int)$stock['AVAILABLE']);
            }
            assertSame([], \CAgent::$agents);
        },
        'new issued cancelled closed and overdue are rejected with WRONG_STATUS and full snapshots preserved' => static function (): void {
            foreach ([
                BookingStatus::New,
                BookingStatus::Issued,
                BookingStatus::Cancelled,
                BookingStatus::Closed,
                BookingStatus::Overdue,
            ] as $status) {
                $pdo = createSqliteConnection();
                $dates = ['2026-12-01', '2026-12-02'];
                seedRestoreStock($pdo, $dates);
                $bookingId = restoreBookingFixture($pdo, $status, $dates);
                UserModel::$administrators = [100 => true];
                $before = restoreState($pdo, $bookingId);

                $exception = expectException(
                    static fn(): array => restoreAdminController(100)->restoreAction($bookingId),
                    \DomainException::class
                );

                assertSame('WRONG_STATUS', $exception->getMessage());
                assertSame($before, restoreState($pdo, $bookingId));
            }
        },
        'R1 restore returns 403 with admin.restore AccessLog and no business changes' => static function (): void {
            $pdo = createSqliteConnection();
            $dates = ['2026-12-01', '2026-12-02'];
            seedRestoreStock($pdo, $dates);
            $bookingId = restoreBookingFixture($pdo, BookingStatus::Archived, $dates);
            UserModel::$administrators = [100 => true, 200 => false];
            $_SERVER['REMOTE_ADDR'] = '192.0.2.135';
            $_SERVER['HTTP_USER_AGENT'] = 'BookingRestoreTest/1.0';
            $before = restoreState($pdo, $bookingId);

            $exception = expectException(
                static fn(): array => restoreAdminController(200)->restoreAction($bookingId),
                AccessDeniedException::class
            );

            assertSame(403, $exception->getCode());
            assertSame(403, Context::getCurrent()->getResponse()->status);
            $log = $pdo->query('SELECT * FROM b_enplus_access_log')->fetch();
            assertSame(200, (int)$log['USER_ID']);
            assertSame('admin.restore', $log['ENDPOINT']);
            assertSame('192.0.2.135', $log['IP']);
            assertSame('BookingRestoreTest/1.0', $log['USER_AGENT']);
            assertSame($before, restoreState($pdo, $bookingId));
        },
        'status UPDATE failure rolls back archived booking and leaves stock untouched' => static function (): void {
            $pdo = createSqliteConnection();
            $dates = ['2026-12-01', '2026-12-02'];
            seedRestoreStock($pdo, $dates);
            $bookingId = restoreBookingFixture($pdo, BookingStatus::Archived, $dates);
            $before = restoreState($pdo, $bookingId);
            $pdo->exec(
                "CREATE TRIGGER fail_restore_status BEFORE UPDATE ON b_enplus_booking
                 WHEN OLD.STATUS = 'archived' AND NEW.STATUS = 'new'
                 BEGIN SELECT RAISE(ABORT, 'forced restore failure'); END"
            );

            expectException(static fn() => (new BookingService())->restore($bookingId), PDOException::class);

            assertSame($before, restoreState($pdo, $bookingId));
            assertTrue(!$pdo->inTransaction());
        },
        'production restore route, R2-only rule and AJAX prefilters are registered' => static function (): void {
            $routes = new RoutingConfigurator();
            require dirname(__DIR__, 2) . '/local/modules/enplus.booking/routes.php';

            $route = $routes->namedRoutes['enplus.booking.booking.restore'] ?? null;
            assertTrue($route !== null);
            assertSame('POST', $route->method);
            assertSame('/booking/api/v1/booking/{id}/restore', $route->uri);
            assertSame('\d+', $route->conditions['id']);
            assertSame([AdminController::class, 'restore'], $route->controllerTarget());

            UserModel::$administrators = [100 => true, 200 => false];
            assertTrue(AdminAccessController::can(100, ActionDictionary::ACTION_BOOKING_RESTORE));
            assertTrue(!AdminAccessController::can(200, ActionDictionary::ACTION_BOOKING_RESTORE));
            $filters = (new AdminController())->configureActions()['restore']['prefilters'];
            assertSame(4, count($filters));
            assertTrue($filters[1] instanceof Authentication);
            assertTrue($filters[2] instanceof HttpMethod);
            assertSame(['POST'], $filters[2]->methods);
            assertTrue($filters[3] instanceof Csrf);
        },
        'onRestored hook receives the archived snapshot after transaction commit' => static function (): void {
            $pdo = createSqliteConnection();
            $dates = ['2026-12-01', '2026-12-02'];
            seedRestoreStock($pdo, $dates);
            $bookingId = restoreBookingFixture($pdo, BookingStatus::Archived, $dates);
            $before = restoreState($pdo, $bookingId);
            $service = new RestoreHookProbe();

            $service->restore($bookingId);

            assertSame($bookingId, $service->restored['bookingId']);
            assertSame($before['booking']['ID'], $service->restored['booking']['ID']);
            assertSame('archived', $service->restored['booking']['STATUS']);
            assertSame(false, $service->restored['transactionActive']);
            assertOnlyRestoreStatusChanged($before, restoreState($pdo, $bookingId));
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking restore unit: {$name}\n";
    }

    return count($tests);
}
