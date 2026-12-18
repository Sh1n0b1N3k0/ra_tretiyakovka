<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Agent\NotificationAgent;
use Bitrix\Main\Mail\Event;
use PDO;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\Unit\addNotificationBooking;
use function Enplus\Tests\Unit\addNotificationUser;
use function Enplus\Tests\Unit\exerciseNotificationDedupLifecycle;
use function Enplus\Tests\Unit\exerciseNotificationT03Semantics;
use function Enplus\Tests\Unit\exerciseNotificationTransportRetry;
use function Enplus\Tests\Unit\notificationMarkers;
use function Enplus\Tests\Unit\notificationRunNow;

function runConcurrentNotificationAgents(PDO $pdo): void
{
    addNotificationUser(88, 'concurrent-dedup@example.test');
    addNotificationBooking(704, 88, 'new', '2026-12-20', '2026-12-21');
    $workers = 4;
    $directory = sys_get_temp_dir() . '/enplus-task128-' . bin2hex(random_bytes(8));
    assertTrue(mkdir($directory, 0700), 'Could not create notification barrier directory');
    $start = $directory . '/start';
    $children = [];

    try {
        for ($worker = 1; $worker <= $workers; $worker++) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                throw new \RuntimeException('pcntl_fork failed');
            }
            if ($pid === 0) {
                try {
                    createMysqlConnection();
                    Event::$delayMicroseconds = 150000;
                    $deadline = microtime(true) + 30;
                    while (!file_exists($start) && microtime(true) < $deadline) {
                        usleep(10000);
                    }
                    if (!file_exists($start)) {
                        exit(3);
                    }
                    NotificationAgent::run(notificationRunNow('2026-12-20 00:30:00'));
                    file_put_contents(
                        $directory . '/worker-' . $worker . '.json',
                        json_encode(['sent' => count(Event::$sent)], JSON_THROW_ON_ERROR)
                    );
                    exit(0);
                } catch (\Throwable $exception) {
                    fwrite(STDERR, "Notification worker {$worker}: {$exception->getMessage()}\n");
                    exit(2);
                }
            }
            $children[$pid] = $worker;
        }

        usleep(300000);
        assertTrue(touch($start), 'Could not release notification workers');
        foreach ($children as $pid => $worker) {
            $waited = pcntl_waitpid($pid, $status);
            assertSame($pid, $waited);
            assertTrue(pcntl_wifexited($status), "Notification worker {$worker} did not exit normally");
            assertSame(0, pcntl_wexitstatus($status), "Notification worker {$worker} failed");
        }
        $children = [];
        $pdo = createMysqlConnection();

        $sent = 0;
        for ($worker = 1; $worker <= $workers; $worker++) {
            $result = json_decode(
                file_get_contents($directory . '/worker-' . $worker . '.json'),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $sent += (int)$result['sent'];
        }
        assertSame(1, $sent);
        assertSame('2026-12-20', notificationMarkers($pdo, 704)['NOTIF_T01_DATE']);
        echo "LOAD notification dedup: workers=4 sent=1 marker_writes=1\n";
    } finally {
        foreach ($children as $pid => $worker) {
            pcntl_waitpid($pid, $status);
        }
        foreach (glob($directory . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($directory);
    }
}

function runNotificationDedupIntegrationTests(): int
{
    $tests = [
        'MySQL clean install has nullable Date sent markers and a separate T03 schedule' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            $rows = $pdo->query(
                "SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b_enplus_booking'
                   AND COLUMN_NAME IN (
                       'NOTIF_T01_DATE', 'NOTIF_T02_DATE', 'NOTIF_T03_DATE', 'NOTIF_T03_SCHEDULED_DATE'
                   )
                 ORDER BY COLUMN_NAME"
            )->fetchAll();
            assertSame([
                'NOTIF_T01_DATE', 'NOTIF_T02_DATE', 'NOTIF_T03_DATE', 'NOTIF_T03_SCHEDULED_DATE',
            ], array_column($rows, 'COLUMN_NAME'));
            foreach ($rows as $row) {
                assertSame('date', $row['DATA_TYPE']);
                assertSame('YES', $row['IS_NULLABLE']);
            }
        },
        'MySQL same-day dedup, next-day silence and new valid T01/T02 triggers preserve exact markers' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            exerciseNotificationDedupLifecycle($pdo);
        },
        'MySQL transport exception leaves no marker and retry sends only once' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            exerciseNotificationTransportRetry($pdo);
        },
        'MySQL T03 scheduled/sent semantics cover first send, dedup, new schedule and transport retry' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            exerciseNotificationT03Semantics($pdo);
        },
        'MySQL four concurrent agents send one primary email and commit one marker' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            runConcurrentNotificationAgents($pdo);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Notification dedup MySQL: {$name}\n";
    }

    return count($tests);
}
