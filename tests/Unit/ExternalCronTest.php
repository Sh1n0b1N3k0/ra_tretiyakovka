<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Agent\BookingAgent;
use Beta\Enplus\Booking\Agent\CronRunner;
use Beta\Enplus\Booking\Agent\NotificationAgent;
use Beta\Enplus\Booking\Agent\OverdueAgent;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;

function runExternalCronUnitTests(): int
{
    $tests = [
        'default Y preserves CAgent registration while N suppresses every new agent and removal stays safe' => static function (): void {
            $root = dirname(__DIR__, 2);
            $defaults = require $root . '/local/modules/enplus.booking/default_option.php';
            assertSame('Y', $enplus_booking_default_option['use_cagent_scheduler']);
            assertSame(40, $enplus_booking_default_option['mail_cron_max_batches']);

            createSqliteConnection();
            NotificationAgent::register();
            OverdueAgent::register();
            BookingAgent::schedule(42);
            assertSame(3, count(\CAgent::$agents));
            BookingAgent::remove(42);

            Option::set('enplus.booking', 'use_cagent_scheduler', 'N');
            \CAgent::reset();
            NotificationAgent::register();
            OverdueAgent::register();
            BookingAgent::schedule(43);
            assertSame([], \CAgent::$agents);
            require_once $root . '/local/modules/enplus.booking/install/index.php';
            (new \enplus_booking())->InstallAgents();
            assertSame([], \CAgent::$agents);
            BookingAgent::remove(43);
            assertSame([], \CAgent::$agents);

            Option::set('enplus.booking', 'use_cagent_scheduler', 'Y');
            (new \enplus_booking())->InstallAgents();
            assertSame(2, count(\CAgent::$agents));
        },
        'injected queue stops exactly after the last pending mail batch' => static function (): void {
            createSqliteConnection();
            Option::set('enplus.booking', 'mail_cron_max_batches', 10);
            $pending = 3;
            $executed = 0;
            $runner = new CronRunner(
                static function () use (&$pending, &$executed): void {
                    $pending--;
                    $executed++;
                },
                static function () use (&$pending): bool {
                    return $pending > 0;
                }
            );

            $result = $runner->run('mail_drain');

            assertSame(3, $executed);
            assertSame(0, $pending);
            assertSame([
                'operation' => 'mail_drain',
                'status' => 'completed',
                'mail_batches' => 3,
            ], $result);
        },
        'large queue respects max batches and non-positive values fall back to forty bounded calls' => static function (): void {
            createSqliteConnection();
            Option::set('enplus.booking', 'mail_cron_max_batches', 2);
            $executed = 0;
            $execute = static function () use (&$executed): void {
                $executed++;
            };
            $pending = static fn(): bool => true;
            $runner = new CronRunner($execute, $pending);
            assertSame(2, $runner->run('mail_drain')['mail_batches']);
            assertSame(2, $executed);

            foreach ([0, -5] as $invalid) {
                Option::set('enplus.booking', 'mail_cron_max_batches', $invalid);
                $executed = 0;
                $runner = new CronRunner($execute, $pending);
                assertSame(40, $runner->run('mail_drain')['mail_batches']);
                assertSame(40, $executed);
            }
        },
        'whitelist operations run existing agents with one final drain and unknown operations are rejected' => static function (): void {
            createSqliteConnection();
            $calls = 0;
            $runner = new CronRunner(
                static function () use (&$calls): void {
                    $calls++;
                },
                static fn(): bool => false
            );
            foreach (['notifications', 'overdue', 'all'] as $operation) {
                $result = $runner->run($operation);
                assertSame($operation, $result['operation']);
                assertSame(0, $result['mail_batches']);
            }
            assertSame(0, $calls);
            expectException(static fn(): array => $runner->run('unknown'), \InvalidArgumentException::class);
        },
        'CronRunner is available through DI and registered in include map and services' => static function (): void {
            createSqliteConnection();
            $runner = ServiceLocator::getInstance()->get(CronRunner::class);
            assertTrue($runner instanceof CronRunner);
            $root = dirname(__DIR__, 2);
            $settings = require $root . '/local/modules/enplus.booking/.settings.php';
            assertSame(CronRunner::class, $settings['services']['value'][CronRunner::class]['className']);
            $include = file_get_contents($root . '/local/modules/enplus.booking/include.php');
            assertTrue(str_contains($include, "'Beta\\Enplus\\Booking\\Agent\\CronRunner'"));
        },
        'CLI entry points enforce CLI guard, docroot candidates, safe prolog order and STDERR failures' => static function (): void {
            $root = dirname(__DIR__, 2) . '/local/modules/enplus.booking/cron/';
            foreach (['run_notifications.php', 'run_overdue.php', 'drain_mail.php'] as $file) {
                $source = file_get_contents($root . $file);
                assertTrue(is_string($source));
                assertTrue(str_starts_with($source, "<?php\ndeclare(strict_types=1);"));
                assertTrue(str_contains($source, "PHP_SAPI !== 'cli'"));
                assertTrue(str_contains($source, 'http_response_code(403)'));
                assertTrue(str_contains($source, 'dirname(__DIR__, 4)'));
                assertTrue(str_contains($source, 'dirname(__DIR__, 3)'));
                assertTrue(str_contains($source, "Loader::includeModule('enplus.booking')"));
                assertTrue(str_contains($source, 'CronRunner::class'));
                assertTrue(str_contains($source, 'fwrite(STDERR'));
                $prologPosition = strpos($source, 'require_once $documentRoot');
                $outputPosition = strpos($source, 'echo json_encode');
                assertTrue($prologPosition !== false && $outputPosition !== false && $prologPosition < $outputPosition);
                assertTrue(!str_contains($source, 'CHK_EVENT'));
            }
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK External cron unit: {$name}\n";
    }

    return count($tests);
}
