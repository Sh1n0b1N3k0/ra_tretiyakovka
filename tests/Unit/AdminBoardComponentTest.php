<?php
declare(strict_types=1);

require_once __DIR__ . '/AdminBoard/bootstrap.php';

use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\UI\Extension;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;

function resetAdminBoardComponent(int $userId): void
{
    createSqliteConnection();
    UserModel::$administrators = [100 => true, 200 => false];
    Extension::$loaded = [];
    $_SERVER['REMOTE_ADDR'] = '192.0.2.30';
    $_SERVER['HTTP_USER_AGENT'] = 'AdminBoardTest/1.0';

    global $USER;
    $USER = new CUser($userId);
}

$tests = [];

$tests['R2 page includes the class-based board template'] = static function (): void {
    resetAdminBoardComponent(100);
    $component = new EnplusAdminBoardComponent();
    $component->executeComponent();

    assertSame(true, $component->templateIncluded);
    assertTrue(str_starts_with($component->arResult['CONTAINER_ID'], 'enplus-admin-board-'));
    assertSame('R2', $component->arResult['UI_ACCESS']['role']);
    assertSame(true, $component->arResult['UI_ACCESS']['permissions']['booking_issue']);
    assertSame(true, $component->arResult['UI_ACCESS']['permissions']['booking_create_for_other']);
};

$tests['R1 page returns 403 and writes AccessLog without rendering'] = static function (): void {
    resetAdminBoardComponent(200);
    $component = new EnplusAdminBoardComponent();

    try {
        $component->executeComponent();
        throw new RuntimeException('R1 admin.board did not fail');
    } catch (AccessDeniedException $exception) {
        assertSame(403, $exception->getCode());
    }

    assertSame(false, $component->templateIncluded);
    assertSame(403, Context::getCurrent()->getResponse()->status);
    $pdo = Bitrix\Main\Application::getConnection()->getPdo();
    $log = $pdo->query('SELECT * FROM b_enplus_access_log')->fetch();
    assertSame(200, (int)$log['USER_ID']);
    assertSame('admin.board', $log['ENDPOINT']);
    assertSame('192.0.2.30', $log['IP']);
};

$tests['Template exposes the Vue mount point and extensions'] = static function (): void {
    define('B_PROLOG_INCLUDED', true);
    $arResult = [
        'CONTAINER_ID' => 'admin-board-test',
        'UI_ACCESS' => [
            'role' => 'R2',
            'userId' => 100,
            'permissions' => ['admin_workspace' => true, 'booking_issue' => true],
        ],
    ];

    ob_start();
    require dirname(__DIR__, 2) . '/local/components/enplus/admin.board/templates/.default/template.php';
    $output = ob_get_clean();

    assertTrue(str_contains($output, 'data-admin-board'));
    assertTrue(str_contains($output, 'data-admin-board-config'));
    assertTrue(str_contains($output, '&quot;role&quot;:&quot;R2&quot;') || str_contains($output, '"role":"R2"'));
    assertSame(['ui.vue', 'ui.dialogs.messagebox'], Extension::$loaded);
};

$failures = 0;

foreach ($tests as $name => $test) {
    try {
        $test();
        fwrite(STDOUT, "PASS: {$name}\n");
    } catch (Throwable $exception) {
        $failures++;
        fwrite(STDERR, "FAIL: {$name}\n{$exception->getMessage()}\n");
    }
}

fwrite(STDOUT, sprintf("AdminBoard PHP tests: %d passed, %d failed.\n", count($tests) - $failures, $failures));
exit($failures === 0 ? 0 : 1);
