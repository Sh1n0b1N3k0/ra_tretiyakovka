<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Exception\InsufficientCardsException;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\expectException;
use function Enplus\Tests\fetchStock;
use function Enplus\Tests\insertStock;
use function Enplus\Tests\Unit\reservationBooking;
use function Enplus\Tests\Unit\reservationService;

function runReservationConcurrencyTest(\PDO $pdo): void
{
    resetMysqlSchema($pdo);
    insertStock($pdo, '2026-12-20', 25, 0, 25);
    $dates = ['2026-12-20'];
    $bookingIds = [];
    for ($worker = 1; $worker <= 100; $worker++) {
        $bookingIds[$worker] = reservationBooking($dates, 1);
    }

    $barrierDirectory = sys_get_temp_dir() . '/enplus-task112-' . bin2hex(random_bytes(8));
    assertTrue(mkdir($barrierDirectory, 0700), 'Could not create the reservation barrier');
    $startFile = $barrierDirectory . '/start';
    $children = [];
    $successful = 0;
    $insufficient = 0;

    try {
        for ($worker = 1; $worker <= 100; $worker++) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                throw new \RuntimeException('pcntl_fork failed');
            }
            if ($pid === 0) {
                $deadline = microtime(true) + 30;
                while (!file_exists($startFile) && microtime(true) < $deadline) {
                    usleep(10000);
                }
                if (!file_exists($startFile)) {
                    exit(3);
                }

                try {
                    createMysqlConnection();
                    reservationService()->reserve($bookingIds[$worker], $dates, 1);
                    exit(0);
                } catch (InsufficientCardsException) {
                    exit(10);
                } catch (\Throwable $exception) {
                    fwrite(STDERR, "Reservation worker {$worker}: {$exception->getMessage()}\n");
                    exit(2);
                }
            }
            $children[$pid] = $worker;
        }

        usleep(300000);
        assertTrue(touch($startFile), 'Could not release the reservation barrier');
        foreach ($children as $pid => $worker) {
            $waited = pcntl_waitpid($pid, $status);
            assertSame($pid, $waited, "Reservation worker {$worker} was not reaped");
            assertTrue(pcntl_wifexited($status), "Reservation worker {$worker} did not exit normally");
            $exitCode = pcntl_wexitstatus($status);
            if ($exitCode === 0) {
                $successful++;
            } elseif ($exitCode === 10) {
                $insufficient++;
            } else {
                throw new \RuntimeException("Reservation worker {$worker} failed with exit code {$exitCode}");
            }
        }
        $children = [];
    } finally {
        foreach ($children as $pid => $worker) {
            pcntl_waitpid($pid, $status);
        }
        @unlink($startFile);
        @rmdir($barrierDirectory);
    }

    assertSame(25, $successful);
    assertSame(75, $insufficient);
    $pdo = createMysqlConnection();
    $stock = fetchStock($pdo, '2026-12-20');
    assertSame(25, (int)$stock['TOTAL']);
    assertSame(25, (int)$stock['RESERVED']);
    assertSame(0, (int)$stock['AVAILABLE']);
    assertSame(
        0,
        (int)$pdo->query(
            'SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE < 0 OR AVAILABLE <> TOTAL - RESERVED'
        )->fetchColumn()
    );
    echo "LOAD reservation: processes=100 successful={$successful} insufficient={$insufficient} " .
        "available=0 negative=0 invariant_errors=0 transport=service\n";
}

function runReservationIntegrationTests(): int
{
    $tests = [
        'MySQL standalone reserve rolls back TC-0802 and commits a valid range' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-20', 5, 0, 5);
            insertStock($pdo, '2026-12-21', 3, 0, 3);
            $dates = ['2026-12-20', '2026-12-21'];
            $failedBooking = reservationBooking($dates, 5);
            $before = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();

            expectException(
                static fn() => reservationService()->reserve($failedBooking, $dates, 5),
                InsufficientCardsException::class
            );
            assertSame(
                $before,
                $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll()
            );

            $validBooking = reservationBooking($dates, 2);
            reservationService()->reserve($validBooking, $dates, 2);
            foreach (['2026-12-20' => 3, '2026-12-21' => 1] as $date => $available) {
                $stock = fetchStock($pdo, $date);
                assertSame($available, (int)$stock['AVAILABLE']);
                assertSame(2, (int)$stock['RESERVED']);
                assertSame((int)$stock['TOTAL'] - 2, (int)$stock['AVAILABLE']);
            }
        },
        '100 concurrent production reserve calls yield exactly floor(25/1) successes' => static function (): void {
            runReservationConcurrencyTest(createMysqlConnection());
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Reservation MySQL: {$name}\n";
    }

    return count($tests);
}
