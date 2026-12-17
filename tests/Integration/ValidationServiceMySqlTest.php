<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\insertStock;
use function Enplus\Tests\Unit\bookingDto;
use function Enplus\Tests\Unit\validationService;

function seedValidationRange(\PDO $pdo): void
{
    foreach (['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24'] as $date) {
        $available = $date === '2026-12-22' ? 2 : 5;
        insertStock($pdo, $date, 5, 5 - $available, $available);
    }
    insertClosedDate($pdo, '2026-12-23');
}

function runValidationIntegrationTests(): int
{
    $tests = [
        'MySQL D7 validation combines V-03 details with non-blocking V-04' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            seedValidationRange($pdo);
            $service = validationService('2026-12-17 12:00:00');

            $invalid = $service->validate(bookingDto('2026-12-21', '2026-12-24', 5));
            assertSame(['VALIDATION_V03'], $invalid->getErrorCodes());
            assertSame(['2026-12-22'], $invalid->errors[0]['dates']);
            assertSame('V04_CLOSED_DATE_IN_RANGE', $invalid->warnings[0]['code']);
            assertSame(['2026-12-23'], $invalid->warnings[0]['dates']);
            assertSame('2026-12-25', $invalid->returnDate->format('Y-m-d'));

            $valid = $service->validate(bookingDto('2026-12-21', '2026-12-24', 2));
            assertTrue($valid->isValid());
            assertSame([], $valid->errors);
            assertSame('V04_CLOSED_DATE_IN_RANGE', $valid->warnings[0]['code']);
        },
        'MySQL ClosedDate rows drive C-01, C-03 and consecutive holiday returns' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertClosedDate($pdo, '2026-12-24');
            insertClosedDate($pdo, '2026-12-25');
            $service = validationService('2026-12-17 12:00:00');

            assertSame('2026-12-18', $service->calcReturnDate('2026-12-17')->format('Y-m-d'));
            assertSame('2026-12-21', $service->calcReturnDate('2026-12-18')->format('Y-m-d'));
            assertSame('2026-12-28', $service->calcReturnDate('2026-12-23')->format('Y-m-d'));
        },
        'MySQL boundary validation uses only server MSK time' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            insertStock($pdo, '2026-12-21', 6, 0, 6);
            date_default_timezone_set('Asia/Yekaterinburg');

            foreach (['2026-12-21 15:30:00', '2026-12-21 15:59:59'] as $now) {
                $result = validationService($now)->validate(bookingDto('2026-12-21', '2026-12-21'));
                assertTrue($result->isValid(), "{$now} MSK must be allowed");
            }
            foreach (['2026-12-21 16:00:00', '2026-12-21 16:05:00'] as $now) {
                $result = validationService($now)->validate(bookingDto('2026-12-21', '2026-12-21'));
                assertSame(['VALIDATION_V01'], $result->getErrorCodes(), "{$now} MSK must be blocked");
            }
        },
        '100 MySQL validations remain below the 200 ms BP-105 KPI' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            seedValidationRange($pdo);
            $service = validationService('2026-12-17 12:00:00');
            $dto = bookingDto('2026-12-21', '2026-12-24', 1);

            for ($iteration = 0; $iteration < 5; $iteration++) {
                $service->validate($dto);
            }
            $durations = [];
            for ($iteration = 0; $iteration < 100; $iteration++) {
                $started = hrtime(true);
                $result = $service->validate($dto);
                $durations[] = (hrtime(true) - $started) / 1_000_000;
                assertTrue($result->isValid());
                assertSame('2026-12-25', $result->returnDate->format('Y-m-d'));
            }

            $average = array_sum($durations) / count($durations);
            $maximum = max($durations);
            sort($durations);
            $p95 = $durations[(int)ceil(count($durations) * 0.95) - 1];
            assertTrue($maximum < 200.0, sprintf('Maximum validation time was %.3f ms', $maximum));
            assertTrue($average < 200.0, sprintf('Average validation time was %.3f ms', $average));
            echo sprintf(
                "PERF validation: iterations=100 avg_ms=%.3f p95_ms=%.3f max_ms=%.3f limit_ms=200\n",
                $average,
                $p95,
                $maximum
            );
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Validation MySQL: {$name}\n";
    }

    return count($tests);
}
