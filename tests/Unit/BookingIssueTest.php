<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Controller\AdminController;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Engine\CurrentUser;
use DateTimeImmutable;
use DateTimeZone;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;
use function Enplus\Tests\fetchStock;
use function Enplus\Tests\insertStock;

function adminController(int $userId): AdminController
{
    $controller = new AdminController();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function runBookingIssueUnitTests(): int
{
    $tests = [
        'TC-1001 R2 issues new booking in MSK, keeps stock and removes TTL agent' => static function (): void {
            $pdo = createSqliteConnection();
            $date = nextBookingDate();
            insertStock($pdo, $date, 5, 0, 5);
            $created = createThroughController(10, $date, 2);
            UserModel::$administrators = [100 => true];
            $stockBefore = fetchStock($pdo, $date);
            $before = time();

            $response = adminController(100)->issueAction($created['bookingId']);

            assertSame('issued', $response['status']);
            assertSame($created['bookingId'], $response['bookingId']);
            $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $created['bookingId'])->fetch();
            assertSame('issued', $booking['STATUS']);
            assertTrue(!empty($booking['ISSUED_AT']));
            $issuedAt = new DateTimeImmutable($booking['ISSUED_AT'], new DateTimeZone('Europe/Moscow'));
            assertTrue($issuedAt->getTimestamp() >= $before - 2 && $issuedAt->getTimestamp() <= time() + 2);
            assertSame('Europe/Moscow', date_default_timezone_get());
            assertSame($stockBefore, fetchStock($pdo, $date));
            assertSame([], \CAgent::$agents);

            $exception = expectException(
                static fn(): array => adminController(100)->issueAction($created['bookingId']),
                \DomainException::class
            );
            assertTrue(str_starts_with($exception->getMessage(), 'WRONG_STATUS'));
            $afterRepeat = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $created['bookingId'])->fetch();
            assertSame($booking['ISSUED_AT'], $afterRepeat['ISSUED_AT']);
            assertSame($stockBefore, fetchStock($pdo, $date));
        },
        'TC-1802 R1 receives 403 with AccessLog and no business changes' => static function (): void {
            $pdo = createSqliteConnection();
            $date = nextBookingDate();
            insertStock($pdo, $date, 5, 0, 5);
            $created = createThroughController(10, $date, 2);
            UserModel::$administrators = [200 => false];
            $stockBefore = fetchStock($pdo, $date);

            $exception = expectException(
                static fn(): array => adminController(200)->issueAction($created['bookingId']),
                AccessDeniedException::class
            );

            assertSame(403, $exception->getCode());
            $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $created['bookingId'])->fetch();
            assertSame('new', $booking['STATUS']);
            assertTrue(empty($booking['ISSUED_AT']));
            assertSame($stockBefore, fetchStock($pdo, $date));
            assertSame(1, count(\CAgent::$agents));
            $log = $pdo->query('SELECT * FROM b_enplus_access_log')->fetch();
            assertSame('admin.issue', $log['ENDPOINT']);
            assertSame(200, (int)$log['USER_ID']);
        },
        'TC-1801 configured R3 group inherits R2 issue permission' => static function (): void {
            $pdo = createSqliteConnection();
            $date = nextBookingDate();
            insertStock($pdo, $date, 5, 0, 5);
            $created = createThroughController(10, $date);
            UserModel::$administrators = [];
            UserModel::$accessCodes = [300 => ['G3']];
            Option::set('enplus.booking', 'access_r2_group_ids', '3');

            $response = adminController(300)->issueAction($created['bookingId']);

            assertSame('issued', $response['status']);
            assertSame('issued', $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $created['bookingId'])
                ->fetchColumn());
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Booking issue unit: {$name}\n";
    }

    return count($tests);
}
