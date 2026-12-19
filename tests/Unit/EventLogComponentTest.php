<?php
declare(strict_types=1);

require_once __DIR__ . '/EventLog/bootstrap.php';

use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\UI\Extension;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;

function resetEventLogComponent(int $userId): void
{
    createSqliteConnection();
    date_default_timezone_set('UTC');
    Context::getCurrent()->resetResponse();
    UserModel::$administrators = [100 => true, 200 => false];
    UserModel::$accessCodes = [];
    Extension::$loaded = [];
    $_SERVER['REMOTE_ADDR'] = '192.0.2.138';
    $_SERVER['HTTP_USER_AGENT'] = 'EventLogComponentTest/1.0';

    global $USER;
    $USER = new CUser($userId);
}

$tests = [];

$tests['R2 page includes the class-based event log template without API writes'] = static function (): void {
    resetEventLogComponent(100);
    $component = new EnplusEventlogComponent();
    $component->executeComponent();

    assertSame(true, $component->templateIncluded);
    assertTrue(str_starts_with($component->arResult['CONTAINER_ID'], 'enplus-eventlog-'));
    $count = Bitrix\Main\Application::getConnection()->getPdo()
        ->query('SELECT COUNT(*) FROM b_enplus_access_log')->fetchColumn();
    assertSame(0, (int)$count);
};

$tests['R1 direct page access returns 403 and writes an MSK AccessLog without rendering'] = static function (): void {
    resetEventLogComponent(200);
    $component = new EnplusEventlogComponent();

    try {
        $component->executeComponent();
        throw new RuntimeException('R1 eventlog page did not fail');
    } catch (AccessDeniedException $exception) {
        assertSame(403, $exception->getCode());
    }

    assertSame(false, $component->templateIncluded);
    assertSame(403, Context::getCurrent()->getResponse()->status);
    assertSame('Europe/Moscow', date_default_timezone_get());
    $log = Bitrix\Main\Application::getConnection()->getPdo()
        ->query('SELECT * FROM b_enplus_access_log')->fetch();
    assertSame(200, (int)$log['USER_ID']);
    assertSame('eventlog', $log['ENDPOINT']);
    assertSame('192.0.2.138', $log['IP']);
    assertSame('EventLogComponentTest/1.0', $log['USER_AGENT']);
};

$tests['Template exposes only the Vue mount point and escapes the container id'] = static function (): void {
    resetEventLogComponent(100);
    define('B_PROLOG_INCLUDED', true);
    $arResult = ['CONTAINER_ID' => 'eventlog-<script>'];

    ob_start();
    require dirname(__DIR__, 2) . '/local/components/enplus/eventlog/templates/.default/template.php';
    $output = ob_get_clean();

    assertTrue(str_contains($output, 'data-eventlog'));
    assertTrue(str_contains($output, 'eventlog-&lt;script&gt;'));
    assertTrue(!str_contains($output, 'eventlog-<script>'));
    assertSame(['ui.vue'], Extension::$loaded);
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

fwrite(STDOUT, sprintf("EventLog PHP tests: %d passed, %d failed.\n", count($tests) - $failures, $failures));
exit($failures === 0 ? 0 : 1);
