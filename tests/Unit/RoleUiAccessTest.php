<?php
declare(strict_types=1);

namespace {
    require_once __DIR__ . '/BookingForm/bootstrap.php';
}

namespace Enplus\Tests\Unit {

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\BookingAccessPolicy;
use Beta\Enplus\Booking\Service\UiAccessService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\UI\Extension;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;

function resetRoleUiAccess(int $userId): void
{
    createSqliteConnection();
    UserModel::$administrators = [0 => false, 100 => true, 200 => false];
    UserModel::$accessCodes = [];
    Extension::$loaded = [];

    global $USER;
    $USER = new class($userId) {
        public function __construct(private int $id)
        {
        }

        public function GetID(): int
        {
            return $this->id;
        }
    };
}

function roleUiAccess(int $userId): array
{
    $service = ServiceLocator::getInstance()->get(UiAccessService::class);
    assertTrue($service instanceof UiAccessService);

    return $service->forUser($userId);
}

function renderRoleBookingTemplate(int $userId): string
{
    resetRoleUiAccess($userId);
    if (!defined('B_PROLOG_INCLUDED')) {
        define('B_PROLOG_INCLUDED', true);
    }
    $arResult = [
        'CONTAINER_ID' => 'role-ui-' . $userId,
        'QTY' => 1,
        'MAX_QTY' => 6,
        'RETURN_DATE_PREVIEW' => '',
        'DATES' => [],
        'UI_ACCESS' => roleUiAccess($userId),
    ];

    ob_start();
    require dirname(__DIR__, 2) . '/local/components/enplus/booking.form/templates/.default/template.php';

    return ob_get_clean();
}

function runRoleUiAccessUnitTests(): int
{
    $tests = [
        'server UI access map preserves R1 own permissions and exposes R2 controls only to R2' => static function (): void {
            resetRoleUiAccess(200);
            $r1 = roleUiAccess(200);
            assertSame('R1', $r1['role']);
            assertSame(200, $r1['userId']);
            foreach ([
                ActionDictionary::ACTION_AVAILABILITY_VIEW,
                ActionDictionary::ACTION_BOOKING_CREATE,
                ActionDictionary::ACTION_BOOKING_CANCEL_OWN,
                ActionDictionary::ACTION_BOOKING_UPDATE_OWN,
            ] as $permission) {
                assertSame(true, $r1['permissions'][$permission], $permission);
            }
            foreach ([
                ActionDictionary::ACTION_ADMIN_WORKSPACE,
                ActionDictionary::ACTION_BOOKING_ISSUE,
                ActionDictionary::ACTION_BOOKING_CLOSE,
                ActionDictionary::ACTION_BOOKING_UNISSUE,
                ActionDictionary::ACTION_BOOKING_UNCLOSE,
                ActionDictionary::ACTION_BOOKING_RESTORE,
                ActionDictionary::ACTION_BOOKING_CREATE_FOR_OTHER,
                ActionDictionary::ACTION_NSI_VIEW,
                ActionDictionary::ACTION_EVENTLOG_VIEW,
            ] as $permission) {
                assertSame(false, $r1['permissions'][$permission], $permission);
            }

            $r2 = roleUiAccess(100);
            assertSame('R2', $r2['role']);
            foreach ($r2['permissions'] as $permission => $allowed) {
                assertSame(true, $allowed, $permission);
            }

            $anonymous = roleUiAccess(0);
            assertSame('anonymous', $anonymous['role']);
            foreach ($anonymous['permissions'] as $allowed) {
                assertSame(false, $allowed);
            }
        },
        'server menu handler removes NSI and event log for R1 and preserves every R2 link' => static function (): void {
            $menu = static fn(): array => [
                ['ID' => 'booking', 'ROLE_REQUIRED' => 'R1'],
                ['ID' => 'nsi', 'ROLE_REQUIRED' => 'R2'],
                ['ID' => 'eventlog', 'ROLE_REQUIRED' => 'R2'],
                ['ID' => 'parent', 'ITEMS' => [
                    ['ID' => 'my', 'ROLE_REQUIRED' => 'R1'],
                    ['ID' => 'restore', 'ROLE_REQUIRED' => 'R2'],
                ]],
            ];

            resetRoleUiAccess(200);
            $global = [];
            $r1Menu = $menu();
            BookingAccessPolicy::onBuildGlobalMenu($global, $r1Menu);
            assertSame(['booking', 'parent'], array_column($r1Menu, 'ID'));
            assertSame(['my'], array_column(array_values($r1Menu)[1]['ITEMS'], 'ID'));

            resetRoleUiAccess(100);
            $r2Menu = $menu();
            BookingAccessPolicy::onBuildGlobalMenu($global, $r2Menu);
            assertSame(['booking', 'nsi', 'eventlog', 'parent'], array_column($r2Menu, 'ID'));
            assertSame(['my', 'restore'], array_column($r2Menu[3]['ITEMS'], 'ID'));
        },
        'booking page conditionally renders navigation in PHP before first byte with secure default' => static function (): void {
            $r1 = renderRoleBookingTemplate(200);
            assertTrue(str_contains($r1, 'data-booking-navigation'));
            assertTrue(str_contains($r1, 'data-booking-qty'));
            assertTrue(!str_contains($r1, 'data-role-required="R2"'));
            assertTrue(!str_contains($r1, 'data-booking-nsi-link'));
            assertTrue(!str_contains($r1, 'data-booking-log-link'));
            assertTrue(!str_contains($r1, '>Выдать<'));

            $r2 = renderRoleBookingTemplate(100);
            assertTrue(str_contains($r2, 'data-booking-nsi-link'));
            assertTrue(str_contains($r2, 'data-booking-log-link'));
            assertTrue(str_contains($r2, 'Рабочее место') && str_contains($r2, 'a-button__label'));
            assertTrue(str_contains($r2, 'data-booking-qty'));

            $anonymous = renderRoleBookingTemplate(0);
            assertTrue(!str_contains($anonymous, 'data-role-required="R2"'));
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Role UI unit: {$name}\n";
    }

    return count($tests);
}
}
