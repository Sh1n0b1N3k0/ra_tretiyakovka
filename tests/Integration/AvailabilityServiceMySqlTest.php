<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Controller\AvailabilityController;
use Beta\Enplus\Booking\Service\AvailabilityService;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\CurrentUser;
use DateTimeImmutable;
use DateTimeZone;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\insertStock;

final class FixedAvailabilityMysqlService extends AvailabilityService
{
    protected function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-21 12:00:00', new DateTimeZone('Europe/Moscow'));
    }
}

function availabilityMysqlController(int $userId = 10): AvailabilityController
{
    ServiceLocator::getInstance()->set(AvailabilityService::class, new FixedAvailabilityMysqlService());
    $controller = new AvailabilityController();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function seedAvailabilityStock(\PDO $pdo): void
{
    $date = new DateTimeImmutable('2026-12-21');
    for ($day = 0; $day < 8; $day++) {
        $available = $day === 1 ? 5 : 6;
        insertStock($pdo, $date->format('Y-m-d'), 10, 10 - $available, $available);
        $date = $date->modify('+1 day');
    }
    insertClosedDate($pdo, '2026-12-23');
}

function assertDateIndexIsUsed(\PDO $pdo, string $table, string $column, array $allowedKeys): void
{
    $sql = sprintf(
        'EXPLAIN SELECT * FROM %s WHERE %s BETWEEN ? AND ? ORDER BY %s',
        $table,
        $column,
        $column
    );
    $statement = $pdo->prepare($sql);
    $statement->execute(['2026-12-21', '2026-12-28']);
    $plan = $statement->fetch();

    assertTrue(is_array($plan), "EXPLAIN returned no plan for {$table}");
    assertSame('range', $plan['type'], "{$table} date query must use a range scan");
    assertTrue(
        in_array($plan['key'], $allowedKeys, true),
        "Unexpected index for {$table}: " . var_export($plan['key'], true)
    );
}

function runAvailabilityIntegrationTests(): int
{
    $tests = [
        'MySQL matrix is correct and both date ranges use their indexes' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            seedAvailabilityStock($pdo);

            $response = availabilityMysqlController()->getAction(6, '2026-12-21');
            assertSame(8, count($response['dates']));
            assertSame(AvailabilityService::AVAILABLE, $response['dates'][0]['status']);
            assertSame(AvailabilityService::INSUFFICIENT, $response['dates'][1]['status']);
            assertSame(5, $response['dates'][1]['available']);
            assertSame(AvailabilityService::CLOSED, $response['dates'][2]['status']);
            assertSame(0, $response['dates'][2]['available']);
            assertSame('V04', $response['dates'][2]['reason']);
            assertSame('2026-12-22', $response['return_date_preview']);

            assertDateIndexIsUsed($pdo, 'b_enplus_card_stock', 'STOCK_DATE', ['uq_date', 'idx_avail']);
            assertDateIndexIsUsed($pdo, 'b_enplus_closed_date', 'CLOSED_DATE', ['uq_closed_date']);
        },
        '100 AJAX recalculations meet response and recalculation time limits' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            seedAvailabilityStock($pdo);
            $controller = availabilityMysqlController();

            for ($iteration = 0; $iteration < 5; $iteration++) {
                $controller->getAction($iteration % 2 === 0 ? 2 : 6, '2026-12-21');
            }

            $durations = [];
            for ($iteration = 0; $iteration < 100; $iteration++) {
                $quantity = $iteration % 2 === 0 ? 2 : 6;
                $started = hrtime(true);
                $response = $controller->getAction($quantity, '2026-12-21');
                $durations[] = (hrtime(true) - $started) / 1_000_000;
                assertSame(8, count($response['dates']));
                assertSame(
                    $quantity === 2 ? AvailabilityService::AVAILABLE : AvailabilityService::INSUFFICIENT,
                    $response['dates'][1]['status']
                );
            }

            $average = array_sum($durations) / count($durations);
            $maximum = max($durations);
            sort($durations);
            $p95 = $durations[(int)ceil(count($durations) * 0.95) - 1];

            assertTrue($maximum < 100.0, sprintf('Maximum response time was %.3f ms', $maximum));
            assertTrue($average < 200.0, sprintf('Average recalculation time was %.3f ms', $average));
            echo sprintf(
                "PERF availability: iterations=100 avg_ms=%.3f p95_ms=%.3f max_ms=%.3f " .
                "response_limit_ms=100 recalculation_limit_ms=200\n",
                $average,
                $p95,
                $maximum
            );
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Availability MySQL: {$name}\n";
    }

    return count($tests);
}
