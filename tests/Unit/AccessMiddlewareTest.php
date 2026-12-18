<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Controller\AdminController;
use Beta\Enplus\Booking\Controller\AvailabilityController;
use Beta\Enplus\Booking\Controller\BaseController;
use Beta\Enplus\Booking\Controller\BookingController;
use Beta\Enplus\Booking\Controller\EventLogController;
use Beta\Enplus\Booking\Controller\Filter\Access;
use Beta\Enplus\Booking\Controller\NsiController;
use Beta\Enplus\Booking\Controller\UserController;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Event;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use ReflectionMethod;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;

class AccessMiddlewareProbeController extends BaseController
{
    public int $calls = 0;

    protected function actionDefinitions(): array
    {
        return [
            'probe' => [
                'permission' => ActionDictionary::ACTION_ADMIN_WORKSPACE,
                'endpoint' => 'test.probe',
                'prefilters' => [new Authentication(), new HttpMethod(['GET'])],
            ],
        ];
    }

    public function probeAction(): array
    {
        $this->authorizeAction('probe');
        $this->calls++;

        return ['ok' => true];
    }
}

class AccessMiddlewareInheritedController extends AccessMiddlewareProbeController
{
}

class AccessMiddlewareMissingActionController extends AccessMiddlewareProbeController
{
    public function forgottenAction(): array
    {
        return [];
    }
}

class AccessMiddlewareMissingPermissionController extends BaseController
{
    protected function actionDefinitions(): array
    {
        return ['probe' => ['prefilters' => []]];
    }

    public function probeAction(): array
    {
        return [];
    }
}

class AccessMiddlewareUnknownPermissionController extends BaseController
{
    protected function actionDefinitions(): array
    {
        return ['probe' => ['permission' => 'unknown_permission']];
    }

    public function probeAction(): array
    {
        return [];
    }
}

function accessMiddlewareMatrix(): array
{
    $matrix = [];
    $append = static function (string $controller, array $actions) use (&$matrix): void {
        foreach ($actions as $action => $config) {
            $matrix[] = [
                'controller' => $controller,
                'action' => $action,
                'endpoint' => $config['endpoint'],
                'r1_allowed' => $config['r1_allowed'] ?? false,
                'csrf' => $config['csrf'] ?? false,
            ];
        }
    };

    $append(AdminController::class, [
        'issue' => ['endpoint' => 'admin.issue', 'csrf' => true],
        'close' => ['endpoint' => 'admin.close', 'csrf' => true],
        'unclose' => ['endpoint' => 'admin.unclose', 'csrf' => true],
        'unissue' => ['endpoint' => 'admin.unissue', 'csrf' => true],
        'restore' => ['endpoint' => 'admin.restore', 'csrf' => true],
    ]);
    $append(BookingController::class, [
        'create' => ['endpoint' => 'booking.create', 'r1_allowed' => true, 'csrf' => true],
        'cancel' => ['endpoint' => 'booking.cancel', 'r1_allowed' => true, 'csrf' => true],
        'update' => ['endpoint' => 'booking.update', 'r1_allowed' => true, 'csrf' => true],
        'calcDeadline' => ['endpoint' => 'booking.calcDeadline', 'r1_allowed' => true, 'csrf' => true],
        'reset' => ['endpoint' => 'booking.reset', 'r1_allowed' => true, 'csrf' => true],
        'myList' => ['endpoint' => 'booking.myList', 'r1_allowed' => true, 'csrf' => true],
        'adminList' => ['endpoint' => 'booking.adminList'],
    ]);
    $append(NsiController::class, [
        'stockList' => ['endpoint' => 'nsi.stock.list'],
        'stockGet' => ['endpoint' => 'nsi.stock.get'],
        'stockUpdate' => ['endpoint' => 'nsi.stock.update', 'csrf' => true],
        'closeddateAdd' => ['endpoint' => 'nsi.closeddate.add', 'csrf' => true],
        'closeddateDelete' => ['endpoint' => 'nsi.closeddate.delete', 'csrf' => true],
        'settingsGet' => ['endpoint' => 'nsi.settings.get'],
        'settingsUpdate' => ['endpoint' => 'nsi.settings.update', 'csrf' => true],
        'vkemailUpdate' => ['endpoint' => 'nsi.vkemail.update', 'csrf' => true],
        'testEmail' => ['endpoint' => 'nsi.testEmail', 'csrf' => true],
        'calendarUpload' => ['endpoint' => 'nsi.calendar.upload', 'csrf' => true],
    ]);
    $append(AvailabilityController::class, [
        'get' => ['endpoint' => 'availability.get', 'r1_allowed' => true],
    ]);
    $append(EventLogController::class, [
        'list' => ['endpoint' => 'eventlog.list'],
    ]);
    $append(UserController::class, [
        'search' => ['endpoint' => 'user.search'],
    ]);

    return $matrix;
}

function resetAccessMiddleware(): void
{
    createSqliteConnection();
    date_default_timezone_set('UTC');
    UserModel::$administrators = [0 => false, 100 => true, 200 => false];
    UserModel::$accessCodes = [];
    $_SERVER['REMOTE_ADDR'] = '203.0.113.140';
    $_SERVER['HTTP_USER_AGENT'] = 'AccessMiddlewareTest/1.0';
}

function accessMiddlewareController(string $class, int $userId): BaseController
{
    $controller = new $class();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function accessMiddlewareFilter(BaseController $controller, string $action): Access
{
    $filters = $controller->configureActions()[$action]['prefilters'];
    assertTrue($filters[0] instanceof Access);

    return $filters[0];
}

function assertAccessDenied(BaseController $controller, string $action, int $userId, string $endpoint): void
{
    try {
        accessMiddlewareFilter($controller, $action)->onBeforeAction(new Event());
        throw new \RuntimeException('Access was not denied: ' . $endpoint);
    } catch (AccessDeniedException $exception) {
        assertSame(403, $exception->getCode(), $endpoint);
    }

    assertSame(403, Context::getCurrent()->getResponse()->status, $endpoint);
    $logs = \Bitrix\Main\Application::getConnection()->getPdo()
        ->query('SELECT * FROM b_enplus_access_log')->fetchAll();
    assertSame(1, count($logs), $endpoint);
    $log = $logs[0];
    assertSame($userId, (int)$log['USER_ID'], $endpoint);
    assertSame($endpoint, $log['ENDPOINT']);
    assertSame('203.0.113.140', $log['IP'], $endpoint);
    assertSame('AccessMiddlewareTest/1.0', $log['USER_AGENT'], $endpoint);
    assertSame('Europe/Moscow', date_default_timezone_get(), $endpoint);
    $loggedAt = new DateTimeImmutable($log['LOG_TIME'], new DateTimeZone('Europe/Moscow'));
    assertTrue(abs(time() - $loggedAt->getTimestamp()) < 5, 'AccessLog timestamp is not current MSK');
}

function runAccessMiddlewareUnitTests(): int
{
    $tests = [
        'all 25 actions have exactly one leading access filter and preserve Authentication HTTP and CSRF' => static function (): void {
            $matrix = accessMiddlewareMatrix();
            assertSame(25, count($matrix));
            foreach ($matrix as $case) {
                $controller = accessMiddlewareController($case['controller'], 100);
                $config = $controller->configureActions()[$case['action']];
                $filters = $config['prefilters'];
                assertSame(1, count(array_filter($filters, static fn($filter): bool => $filter instanceof Access)));
                assertTrue($filters[0] instanceof Access, $case['endpoint']);
                assertTrue($filters[1] instanceof Authentication, $case['endpoint']);
                assertTrue($filters[2] instanceof HttpMethod, $case['endpoint']);
                assertSame($case['csrf'], isset($filters[3]) && $filters[3] instanceof Csrf, $case['endpoint']);
                assertTrue(!isset($config['permission']) && !isset($config['endpoint']));

                $second = $controller->configureActions()[$case['action']]['prefilters'];
                assertSame(1, count(array_filter($second, static fn($filter): bool => $filter instanceof Access)));
            }
        },
        'R2 passes every action prefilter and repeated action guards never write AccessLog' => static function (): void {
            resetAccessMiddleware();
            foreach (accessMiddlewareMatrix() as $case) {
                $controller = accessMiddlewareController($case['controller'], 100);
                accessMiddlewareFilter($controller, $case['action'])->onBeforeAction(new Event());
                $controller->authorizeAction($case['action']);
            }
            assertSame(0, (int)\Bitrix\Main\Application::getConnection()->getPdo()
                ->query('SELECT COUNT(*) FROM b_enplus_access_log')->fetchColumn());
        },
        'R1 keeps only self permissions and every R2 action denial logs all fields exactly once' => static function (): void {
            foreach (accessMiddlewareMatrix() as $case) {
                resetAccessMiddleware();
                $controller = accessMiddlewareController($case['controller'], 200);
                if ($case['r1_allowed']) {
                    accessMiddlewareFilter($controller, $case['action'])->onBeforeAction(new Event());
                    assertSame(0, (int)\Bitrix\Main\Application::getConnection()->getPdo()
                        ->query('SELECT COUNT(*) FROM b_enplus_access_log')->fetchColumn(), $case['endpoint']);
                } else {
                    assertAccessDenied($controller, $case['action'], 200, $case['endpoint']);
                }
            }
        },
        'anonymous is denied and logged exactly once for every action including R1 endpoints' => static function (): void {
            foreach (accessMiddlewareMatrix() as $case) {
                resetAccessMiddleware();
                assertAccessDenied(
                    accessMiddlewareController($case['controller'], 0),
                    $case['action'],
                    0,
                    $case['endpoint']
                );
            }
        },
        'direct REST-style invocation of every action also denies anonymous before arguments reach business code' => static function (): void {
            foreach (accessMiddlewareMatrix() as $case) {
                resetAccessMiddleware();
                $controller = accessMiddlewareController($case['controller'], 0);
                $method = new ReflectionMethod($controller, $case['action'] . 'Action');
                $arguments = [];
                foreach ($method->getParameters() as $parameter) {
                    if ($parameter->isOptional()) {
                        continue;
                    }
                    $type = $parameter->getType();
                    $arguments[] = match ($type instanceof \ReflectionNamedType ? $type->getName() : 'mixed') {
                        'int' => 1,
                        'string' => '2026-12-17',
                        'array' => [],
                        'bool' => false,
                        default => null,
                    };
                }

                try {
                    $method->invokeArgs($controller, $arguments);
                    throw new \RuntimeException('Direct action was not denied: ' . $case['endpoint']);
                } catch (AccessDeniedException $exception) {
                    assertSame(403, $exception->getCode(), $case['endpoint']);
                }
                $logs = \Bitrix\Main\Application::getConnection()->getPdo()
                    ->query('SELECT * FROM b_enplus_access_log')->fetchAll();
                assertSame(1, count($logs), $case['endpoint']);
                assertSame($case['endpoint'], $logs[0]['ENDPOINT']);
                assertSame(0, (int)$logs[0]['USER_ID']);
            }
        },
        'secure default rejects missing action maps and unknown permissions while inherited maps remain valid' => static function (): void {
            resetAccessMiddleware();
            assertTrue((new ReflectionMethod(BaseController::class, 'configureActions'))->isFinal());

            try {
                (new AccessMiddlewareMissingActionController())->configureActions();
                throw new \RuntimeException('Missing action map was accepted');
            } catch (LogicException $exception) {
                assertTrue(str_contains($exception->getMessage(), 'forgotten'));
            }
            foreach ([
                new AccessMiddlewareMissingPermissionController(),
                new AccessMiddlewareUnknownPermissionController(),
            ] as $controller) {
                try {
                    $controller->configureActions();
                    throw new \RuntimeException('Unsafe permission map was accepted');
                } catch (LogicException) {
                }
            }

            $inherited = accessMiddlewareController(AccessMiddlewareInheritedController::class, 100);
            accessMiddlewareFilter($inherited, 'probe')->onBeforeAction(new Event());
            assertSame(['ok' => true], $inherited->probeAction());
            assertSame(1, $inherited->calls);
        },
        'access filter runs before business action and direct fallback remains idempotent without double logs' => static function (): void {
            resetAccessMiddleware();
            $denied = accessMiddlewareController(AccessMiddlewareProbeController::class, 200);
            try {
                accessMiddlewareFilter($denied, 'probe')->onBeforeAction(new Event());
                $denied->probeAction();
            } catch (AccessDeniedException) {
            }
            assertSame(0, $denied->calls);
            assertSame(1, (int)\Bitrix\Main\Application::getConnection()->getPdo()
                ->query('SELECT COUNT(*) FROM b_enplus_access_log')->fetchColumn());

            resetAccessMiddleware();
            $direct = accessMiddlewareController(AccessMiddlewareProbeController::class, 200);
            try {
                $direct->probeAction();
            } catch (AccessDeniedException) {
            }
            assertSame(0, $direct->calls);
            assertSame(1, (int)\Bitrix\Main\Application::getConnection()->getPdo()
                ->query('SELECT COUNT(*) FROM b_enplus_access_log')->fetchColumn());
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Access middleware unit: {$name}\n";
    }

    return count($tests);
}
