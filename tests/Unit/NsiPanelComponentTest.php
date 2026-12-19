<?php
declare(strict_types=1);

require_once __DIR__ . '/NsiPanel/bootstrap.php';

use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Model\CardStockTable;
use Beta\Enplus\Booking\Model\ClosedDateTable;
use Beta\Enplus\Booking\Service\NsiService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\UI\Extension;

function assertPanelSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            ($message !== '' ? $message . ': ' : '')
            . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function assertPanelContains(string $needle, string $haystack): void
{
    if (!str_contains($haystack, $needle)) {
        throw new RuntimeException('Expected output to contain: ' . $needle);
    }
}

function resetPanelEnvironment(int $userId): void
{
    date_default_timezone_set('UTC');
    CardStockTable::reset();
    ClosedDateTable::reset();
    AccessLogTable::reset();
    UserModel::$administrators = [100 => true, 200 => false];
    Option::reset('enplus.booking', [
        'limit_max_cards' => 6,
        'limit_horizon_days' => 7,
        'limit_active_bookings' => 1,
        'limit_form_timeout' => 1800,
        'limit_deadline_hour' => 16,
        'issue_window_start' => '14:00',
        'issue_window_end' => '18:00',
        'return_deadline_hour' => 12,
        'backup_email' => 'backup@example.com',
        'archive_days' => 7,
    ]);
    Context::getCurrent()->resetResponse();
    ServiceLocator::getInstance()->reset();
    ServiceLocator::getInstance()->add(NsiService::class, new NsiService());
    Extension::$loaded = [];
    $_SERVER['REMOTE_ADDR'] = '192.0.2.20';
    $_SERVER['HTTP_USER_AGENT'] = 'NsiPanelComponentTest/1.0';

    global $USER;
    $USER = new CUser($userId);
}

function seedPanelStock(): void
{
    CardStockTable::seed([
        [
            'ID' => 1,
            'STOCK_DATE' => '2026-12-20',
            'TOTAL' => 10,
            'RESERVED' => 4,
            'AVAILABLE' => 6,
            'UPDATED_AT' => new DateTime('2026-12-16 12:00:00'),
        ],
    ]);
}

function seedPanelClosedDates(): void
{
    ClosedDateTable::seed([
        [
            'ID' => 1,
            'CLOSED_DATE' => '2026-12-23',
            'SOURCE' => 'manual',
            'NOTE' => null,
            'CREATED_AT' => new DateTime('2026-12-16 12:00:00'),
        ],
        [
            'ID' => 2,
            'CLOSED_DATE' => '2026-12-22',
            'SOURCE' => 'import',
            'NOTE' => null,
            'CREATED_AT' => new DateTime('2026-12-16 12:00:00'),
        ],
    ]);
}

$tests = [];

$tests['R2 receives CardStock values and the template is included'] = static function (): void {
    resetPanelEnvironment(100);
    seedPanelStock();
    seedPanelClosedDates();
    $component = new EnplusNsiPanelComponent();

    $component->executeComponent();

    assertPanelSame(true, $component->templateIncluded);
    assertPanelSame('20.12.2026', $component->arResult['STOCKS'][0]['display_date']);
    assertPanelSame('2026-12-20', $component->arResult['STOCKS'][0]['date']);
    assertPanelSame(10, $component->arResult['STOCKS'][0]['total']);
    assertPanelSame(6, $component->arResult['STOCKS'][0]['available']);
    assertPanelSame(4, $component->arResult['STOCKS'][0]['reserved']);
    assertPanelSame(
        ['2026-12-22', '2026-12-23'],
        array_column($component->arResult['CLOSED_DATES'], 'date')
    );
    assertPanelSame('22.12.2026', $component->arResult['CLOSED_DATES'][0]['display_date']);
    assertPanelSame('import', $component->arResult['CLOSED_DATES'][0]['source']);
    assertPanelSame('backup@example.com', $component->arResult['SETTINGS']['backup_email']);
    assertPanelSame([], AccessLogTable::all());
    assertPanelSame('Europe/Moscow', date_default_timezone_get());
};

$tests['R1 receives HTTP 403 and the page attempt is logged in MSK'] = static function (): void {
    resetPanelEnvironment(200);
    seedPanelStock();
    $component = new EnplusNsiPanelComponent();

    try {
        $component->executeComponent();
        throw new RuntimeException('AccessDeniedException was not thrown');
    } catch (AccessDeniedException $exception) {
        assertPanelSame(403, $exception->getCode());
    }

    assertPanelSame(false, $component->templateIncluded);
    assertPanelSame(403, Context::getCurrent()->getResponse()->status);
    $logs = AccessLogTable::all();
    assertPanelSame(1, count($logs));
    assertPanelSame(200, $logs[0]['USER_ID']);
    assertPanelSame('nsi.panel', $logs[0]['ENDPOINT']);
    assertPanelSame('192.0.2.20', $logs[0]['IP']);
    assertPanelSame('NsiPanelComponentTest/1.0', $logs[0]['USER_AGENT']);
    assertPanelSame('+03:00', $logs[0]['LOG_TIME']->format('P'));
};

$tests['Template renders server values, safe JSON and loads Vue 2 integration'] = static function (): void {
    define('B_PROLOG_INCLUDED', true);
    $arResult = [
        'CONTAINER_ID' => 'enplus-nsi-panel-test',
        'STOCKS' => [
            [
                'date' => '2026-12-20',
                'display_date' => '20.12.2026',
                'total' => 10,
                'available' => 6,
                'reserved' => 4,
            ],
        ],
        'CLOSED_DATES' => [
            [
                'id' => 1,
                'date' => '2026-12-23',
                'display_date' => '23.12.2026',
                'source' => 'manual',
                'note' => null,
            ],
        ],
        'SETTINGS' => ['backup_email' => 'backup@example.com'],
    ];

    ob_start();
    require dirname(__DIR__, 2)
        . '/local/components/enplus/nsi.panel/templates/.default/template.php';
    $output = ob_get_clean();

    assertPanelContains('data-nsi-panel', $output);
    assertPanelContains('data-nsi-panel-items', $output);
    assertPanelContains('20.12.2026', $output);
    assertPanelContains('"total":10', $output);
    assertPanelContains('"available":6', $output);
    assertPanelContains('"reserved":4', $output);
    assertPanelContains('data-nsi-panel-closed-dates', $output);
    assertPanelContains('23.12.2026', $output);
    assertPanelContains('"date":"2026-12-23"', $output);
    assertPanelContains('data-nsi-panel-settings', $output);
    assertPanelContains('"backup_email":"backup@example.com"', $output);
    assertPanelSame(['ui.vue', 'ui.dialogs.messagebox'], Extension::$loaded);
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
    "NsiPanel PHP tests with Bitrix test doubles: %d passed, %d failed.\n",
    count($tests) - $failures,
    $failures
));

exit($failures === 0 ? 0 : 1);
