<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Dto\BookingDto;
use Beta\Enplus\Booking\Enum\BookingStatus;
use Beta\Enplus\Booking\Exception\BookingValidationException;
use Beta\Enplus\Booking\Service\BookingService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Routing\RoutingConfigurator;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\insertStock;

function updateDatePair(): array
{
    $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow'));
    for ($day = 1; $day <= 6; $day++) {
        $first = $today->modify("+{$day} days");
        $second = $first->modify('+1 day');
        if ((int)$first->format('N') <= 5 && (int)$second->format('N') <= 5) {
            return [$first->format('Y-m-d'), $second->format('Y-m-d')];
        }
    }

    throw new \RuntimeException('No weekday pair in the booking horizon');
}

function createUpdateFixture(PDO $pdo, int $userId = 10, int $ownerId = 10): array
{
    [$oldDate, $newDate] = updateDatePair();
    $dates = [];
    $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow'));
    for ($day = 0; $day <= 7; $day++) {
        $date = $today->modify("+{$day} days")->format('Y-m-d');
        $dates[] = $date;
        insertStock($pdo, $date, 10, 0, 10);
    }
    $bookingId = ServiceLocator::getInstance()->get(BookingService::class)->create([
        'USER_ID' => $userId,
        'OWNER_ID' => $ownerId,
        'DATE_FROM' => $oldDate,
        'DATE_TO' => $oldDate,
        'RETURN_DATE' => $oldDate,
        'CARD_QTY' => 2,
    ]);

    return [$bookingId, $oldDate, $newDate, $dates];
}

function updateState(PDO $pdo, int $bookingId): array
{
    return [
        'booking' => $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch(),
        'stock' => $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll(),
        'count' => (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_booking')->fetchColumn(),
    ];
}

function runBookingUpdateUnitTests(): int
{
    $tests = [
        'owner updates the same new booking with self reservation excluded and immutable identity' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [];
            [$bookingId, $oldDate, $newDate] = createUpdateFixture($pdo);

            $response = bookingController(10)->updateAction($bookingId, $newDate, $newDate, 4);

            assertSame($bookingId, $response['bookingId']);
            assertSame($oldDate, $response['old']['dateFrom']);
            assertSame($newDate, $response['dateFrom']);
            $state = updateState($pdo, $bookingId);
            assertSame(1, $state['count']);
            assertSame(10, (int)$state['booking']['USER_ID']);
            assertSame(10, (int)$state['booking']['OWNER_ID']);
            assertSame($newDate, $state['booking']['DATE_FROM']);
            assertSame($newDate, $state['booking']['DATE_TO']);
            assertSame(4, (int)$state['booking']['CARD_QTY']);
            assertTrue($state['booking']['RETURN_DATE'] > $newDate);
            assertSame(0, (int)$pdo->query('SELECT RESERVED FROM b_enplus_card_stock WHERE STOCK_DATE = ' . $pdo->quote($oldDate))->fetchColumn());
            assertSame(4, (int)$pdo->query('SELECT RESERVED FROM b_enplus_card_stock WHERE STOCK_DATE = ' . $pdo->quote($newDate))->fetchColumn());

            $sameDate = bookingController(10)->updateAction($bookingId, $newDate, $newDate, 6);
            assertSame(6, $sameDate['cardQty']);
            assertSame(1, updateState($pdo, $bookingId)['count']);
        },
        'R2 can update any new booking while USER_ID and OWNER_ID stay unchanged' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [100 => true];
            [$bookingId, , $newDate] = createUpdateFixture($pdo, 99, 10);

            $response = bookingController(100)->updateAction($bookingId, $newDate, $newDate, 3);
            $booking = updateState($pdo, $bookingId)['booking'];

            assertSame($bookingId, $response['bookingId']);
            assertSame(99, (int)$booking['USER_ID']);
            assertSame(10, (int)$booking['OWNER_ID']);
            assertSame(3, (int)$booking['CARD_QTY']);
        },
        'foreign R1 gets 403 and AccessLog without any update' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [100 => true, 200 => false];
            [$bookingId, , $newDate] = createUpdateFixture($pdo);
            $before = updateState($pdo, $bookingId);

            $exception = expectException(
                static fn(): array => bookingController(200)->updateAction($bookingId, $newDate, $newDate, 3),
                AccessDeniedException::class
            );

            assertSame(403, $exception->getCode());
            assertSame('booking.update', $pdo->query('SELECT ENDPOINT FROM b_enplus_access_log')->fetchColumn());
            assertSame($before, updateState($pdo, $bookingId));
        },
        'issued and validation errors preserve the complete old booking and stock' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [];
            [$bookingId, , $newDate] = createUpdateFixture($pdo);
            ServiceLocator::getInstance()->get(BookingService::class)->issue($bookingId);
            $before = updateState($pdo, $bookingId);
            $wrong = expectException(
                static fn(): array => bookingController(10)->updateAction($bookingId, $newDate, $newDate, 3),
                \DomainException::class
            );
            assertSame('WRONG_STATUS', $wrong->getMessage());
            assertSame($before, updateState($pdo, $bookingId));

            $pdo2 = createSqliteConnection();
            [$id2, , $valid] = createUpdateFixture($pdo2);
            $before2 = updateState($pdo2, $id2);
            $outside = (new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow')))->modify('+8 days')->format('Y-m-d');
            expectException(
                static fn(): array => bookingController(10)->updateAction($id2, $outside, $outside, 1),
                BookingValidationException::class
            );
            assertSame($before2, updateState($pdo2, $id2));
            assertTrue($valid !== '');
        },
        'partial new-range shortage rolls back old release and every booking field' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [];
            [$bookingId, $oldDate, $newDate] = createUpdateFixture($pdo);
            $before = updateState($pdo, $bookingId);
            $pdo->exec('UPDATE b_enplus_card_stock SET RESERVED = 9, AVAILABLE = 1 WHERE STOCK_DATE = ' . $pdo->quote($newDate));

            expectException(
                static fn(): array => bookingController(10)->updateAction($bookingId, $oldDate, $newDate, 2),
                BookingValidationException::class
            );

            $after = updateState($pdo, $bookingId);
            assertSame($before['booking'], $after['booking']);
            assertSame($before['count'], $after['count']);
            assertSame(2, (int)$pdo->query('SELECT RESERVED FROM b_enplus_card_stock WHERE STOCK_DATE = ' . $pdo->quote($oldDate))->fetchColumn());
            assertSame(1, (int)$pdo->query('SELECT AVAILABLE FROM b_enplus_card_stock WHERE STOCK_DATE = ' . $pdo->quote($newDate))->fetchColumn());
        },
        'D7 booking update failure rolls back the complete reswap' => static function (): void {
            $pdo = createSqliteConnection();
            UserModel::$administrators = [];
            [$bookingId, , $newDate] = createUpdateFixture($pdo);
            $before = updateState($pdo, $bookingId);
            $pdo->exec(
                'CREATE TRIGGER fail_booking_update BEFORE UPDATE ON b_enplus_booking ' .
                'WHEN OLD.ID = ' . $bookingId . " BEGIN SELECT RAISE(ABORT, 'forced update failure'); END"
            );

            expectException(
                static fn(): array => bookingController(10)->updateAction($bookingId, $newDate, $newDate, 4),
                PDOException::class
            );
            assertSame($before, updateState($pdo, $bookingId));
        },
        'production PUT update route and AJAX prefilters are registered' => static function (): void {
            $routes = new RoutingConfigurator();
            require dirname(__DIR__, 2) . '/local/modules/enplus.booking/routes.php';
            $route = $routes->namedRoutes['enplus.booking.booking.update'] ?? null;
            assertTrue($route !== null);
            assertSame('PUT', $route->method);
            assertSame('/booking/api/v1/booking/{id}', $route->uri);
            assertSame(['POST', 'PUT'], (new \Beta\Enplus\Booking\Controller\BookingController())->configureActions()['update']['prefilters'][2]->methods);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking update unit: {$name}\n";
    }

    return count($tests);
}
