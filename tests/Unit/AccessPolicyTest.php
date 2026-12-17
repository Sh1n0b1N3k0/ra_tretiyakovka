<?php
declare(strict_types=1);

require_once __DIR__ . '/Access/bootstrap.php';

use Beta\Enplus\Booking\Access\AccessPolicyInterface;
use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\AvailabilityAccessController;
use Beta\Enplus\Booking\Access\BookingAccessPolicy;
use Beta\Enplus\Booking\Access\NsiAccessController;
use Beta\Enplus\Booking\Access\Rule\CanIssueRule;
use Bitrix\Main\Access\AccessController;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;

use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;

function resetAccessEnvironment(): void
{
    Option::reset('enplus.booking', ['access_r2_group_ids' => '']);
    ServiceLocator::getInstance()->reset();
    UserModel::$administrators = [];
    UserModel::$accessCodes = [];
    EventManager::$handlers = [];
}

function accessUser(int $userId, bool $admin = false, array $accessCodes = []): UserModel
{
    UserModel::$administrators[$userId] = $admin;
    UserModel::$accessCodes[$userId] = $accessCodes;

    return UserModel::createFromId($userId);
}

$tests = [];

$tests['Anonymous users are denied every R1 and R2 permission'] = static function (): void {
    resetAccessEnvironment();
    $policy = new BookingAccessPolicy();
    $anonymous = accessUser(0);

    assertSame(BookingAccessPolicy::ROLE_ANONYMOUS, $policy->getRole($anonymous));

    foreach (array_merge(
        $policy->getPermissionsForRole(BookingAccessPolicy::ROLE_R1),
        $policy->getPermissionsForRole(BookingAccessPolicy::ROLE_R2)
    ) as $permission) {
        assertTrue(!$policy->can($anonymous, $permission), 'Anonymous permission granted: ' . $permission);
    }
};

$tests['R1 receives only self-booking permissions and every admin permission is denied'] = static function (): void {
    resetAccessEnvironment();
    $policy = new BookingAccessPolicy();
    $user = accessUser(200);

    assertSame(BookingAccessPolicy::ROLE_R1, $policy->getRole($user));
    assertTrue($policy instanceof AccessPolicyInterface);

    foreach ($policy->getPermissionsForRole(BookingAccessPolicy::ROLE_R1) as $permission) {
        assertTrue($policy->can($user, $permission), 'Missing R1 permission: ' . $permission);
    }

    $adminPermissions = array_diff(
        $policy->getPermissionsForRole(BookingAccessPolicy::ROLE_R2),
        $policy->getPermissionsForRole(BookingAccessPolicy::ROLE_R1)
    );

    foreach ($adminPermissions as $permission) {
        assertTrue(!$policy->can($user, $permission), 'R1 admin permission granted: ' . $permission);
    }

    assertTrue(!$policy->can($user, 'unknown_permission'));
};

$tests['R2 administrators receive every R1 and administrator permission'] = static function (): void {
    resetAccessEnvironment();
    $policy = new BookingAccessPolicy();
    $admin = accessUser(100, true);

    assertSame(BookingAccessPolicy::ROLE_R2, $policy->getRole($admin));

    foreach ($policy->getPermissionsForRole(BookingAccessPolicy::ROLE_R2) as $permission) {
        assertTrue($policy->can($admin, $permission), 'Missing R2 permission: ' . $permission);
    }
};

$tests['Configured R2/R3 Bitrix group codes extend R2 without changing secure defaults'] = static function (): void {
    resetAccessEnvironment();
    $policy = new BookingAccessPolicy();
    $groupAdmin = accessUser(300, false, ['G42']);
    $otherUser = accessUser(301, false, ['G43']);

    assertSame(BookingAccessPolicy::ROLE_R1, $policy->getRole($groupAdmin));

    Option::set('enplus.booking', 'access_r2_group_ids', '42, 44; malformed');

    assertSame(BookingAccessPolicy::ROLE_R2, $policy->getRole($groupAdmin));
    assertTrue($policy->can($groupAdmin, ActionDictionary::ACTION_BOOKING_ISSUE));
    assertSame(BookingAccessPolicy::ROLE_R1, $policy->getRole($otherUser));
    assertTrue(!$policy->can($otherUser, ActionDictionary::ACTION_NSI_EDIT));
};

$tests['AccessController check(CanIssueRule) returns false for R1 and true for R2'] = static function (): void {
    resetAccessEnvironment();
    $controller = AccessController::getInstance();

    assertTrue(!$controller->check(new CanIssueRule(), accessUser(200)));
    assertTrue($controller->check(new CanIssueRule(), accessUser(100, true)));
};

$tests['Existing availability and NSI controllers use the same policy without regressions'] = static function (): void {
    resetAccessEnvironment();
    accessUser(200);
    accessUser(100, true);

    assertTrue(AvailabilityAccessController::can(200, ActionDictionary::ACTION_AVAILABILITY_VIEW));
    assertTrue(!NsiAccessController::can(200, ActionDictionary::ACTION_NSI_VIEW));
    assertTrue(!NsiAccessController::can(200, ActionDictionary::ACTION_NSI_EDIT));
    assertTrue(NsiAccessController::can(100, ActionDictionary::ACTION_NSI_VIEW));
    assertTrue(NsiAccessController::can(100, ActionDictionary::ACTION_NSI_EDIT));
    assertTrue(AvailabilityAccessController::can(100, ActionDictionary::ACTION_AVAILABILITY_VIEW));
};

$tests['Module registers the policy service and menu event handler in code'] = static function (): void {
    resetAccessEnvironment();
    $root = dirname(__DIR__, 2);
    $settings = require $root . '/local/modules/enplus.booking/.settings.php';

    assertSame(
        BookingAccessPolicy::class,
        $settings['services']['value'][BookingAccessPolicy::class]['className']
    );

    require_once $root . '/local/modules/enplus.booking/include.php';

    assertTrue(isset(Loader::$registrations['enplus.booking'][BookingAccessPolicy::class]));
    assertTrue(EventManager::$handlers !== []);
    assertSame('main', EventManager::$handlers[0][0]);
    assertSame('OnBuildGlobalMenu', EventManager::$handlers[0][1]);
    assertSame([BookingAccessPolicy::class, 'onBuildGlobalMenu'], EventManager::$handlers[0][2]);
};

$tests['Menu filtering is supplemental and never grants server permissions'] = static function (): void {
    resetAccessEnvironment();
    global $USER;
    $USER = new CUser(200);
    accessUser(200);
    $globalMenu = [];
    $moduleMenu = [
        ['ID' => 'booking', 'ROLE_REQUIRED' => 'R1'],
        ['ID' => 'admin', 'ROLE_REQUIRED' => 'R2'],
        ['ID' => 'parent', 'ITEMS' => [
            ['ID' => 'nsi', 'ROLE_REQUIRED' => 'R2'],
            ['ID' => 'my', 'ROLE_REQUIRED' => 'R1'],
        ]],
    ];

    BookingAccessPolicy::onBuildGlobalMenu($globalMenu, $moduleMenu);

    assertSame(['booking', 'parent'], array_column($moduleMenu, 'ID'));
    $parent = array_values($moduleMenu)[1];
    assertSame(['my'], array_column($parent['ITEMS'], 'ID'));
    assertTrue(!NsiAccessController::can(200, ActionDictionary::ACTION_NSI_VIEW));
};

$failures = 0;

foreach ($tests as $name => $test) {
    try {
        $test();
        fwrite(STDOUT, "PASS: {$name}\n");
    } catch (Throwable $exception) {
        $failures++;
        fwrite(STDERR, "FAIL: {$name}\n{$exception->getMessage()}\n{$exception->getTraceAsString()}\n");
    }
}

fwrite(STDOUT, sprintf(
    "AccessPolicy tests with Bitrix test doubles: %d passed, %d failed.\n",
    count($tests) - $failures,
    $failures
));

exit($failures === 0 ? 0 : 1);
