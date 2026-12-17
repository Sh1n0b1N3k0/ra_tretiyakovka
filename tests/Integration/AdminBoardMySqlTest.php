<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Service\AdminBoardService;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\Unit\addAdminBoardBooking;
use function Enplus\Tests\Unit\addAdminBoardUser;

function runAdminBoardIntegrationTests(): int
{
    $tests = [
        'MySQL adminList D7 sorting and user enrichment match the board contract' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $pdo->exec('DROP TABLE IF EXISTS b_enplus_test_user');
            $pdo->exec('CREATE TABLE b_enplus_test_user (
                ID INT UNSIGNED NOT NULL PRIMARY KEY,
                EMAIL VARCHAR(255) NULL,
                NAME VARCHAR(100) NULL,
                LAST_NAME VARCHAR(100) NULL,
                LOGIN VARCHAR(100) NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            addAdminBoardUser(10, 'MySQL', 'mysql-owner@example.test');
            addAdminBoardUser(11, 'Admin', 'mysql-admin@example.test');
            addAdminBoardBooking(502, 'new', '2026-12-20', '2026-12-23', '2026-12-16 10:00:00');
            addAdminBoardBooking(501, 'new', '2026-12-19', '2026-12-22', '2026-12-16 10:01:00');
            addAdminBoardBooking(503, 'issued', '2026-12-17', '2026-12-22', '2026-12-16 10:02:00', isOverdue: 'Y');
            addAdminBoardBooking(504, 'cancelled', '2026-12-17', '2026-12-21', '2026-12-16 10:03:00');

            $board = (new AdminBoardService())->getBoard();

            assertSame([501, 502], array_column($board['new'], 'id'));
            assertSame([503], array_column($board['issued'], 'id'));
            assertSame([504], array_column($board['done'], 'id'));
            assertSame('mysql-owner@example.test', $board['new'][0]['owner_email']);
            assertSame('mysql-admin@example.test', $board['new'][0]['initiator_email']);
            assertSame('2026-12-16T09:00:00+03:00', $board['new'][0]['created_at']);
            assertSame(true, $board['new'][0]['is_sla_overdue']);
            assertSame(false, $board['issued'][0]['is_sla_overdue']);
            assertSame(true, $board['issued'][0]['is_overdue']);
            assertSame(false, $board['new'][0]['is_overdue']);
            assertTrue(str_ends_with($board['server_time'], '+03:00'));
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Admin board MySQL: {$name}\n";
    }

    return count($tests);
}
