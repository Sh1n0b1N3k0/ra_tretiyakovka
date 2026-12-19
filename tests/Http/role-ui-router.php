<?php
declare(strict_types=1);

use function Enplus\Tests\Unit\renderRoleBookingTemplate;
use function Enplus\Tests\Unit\roleUiAccess;

require_once __DIR__ . '/../Unit/RoleUiAccessTest.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/health') {
    header('Content-Type: application/json');
    echo '{"status":"ok"}';
    return;
}
if ($path !== '/role-ui') {
    http_response_code(404);
    echo 'Not found';
    return;
}

$role = (string)($_GET['role'] ?? 'R1');
$userId = $role === 'R2' ? 100 : 200;
$bookingTemplate = renderRoleBookingTemplate($userId);
$adminTemplate = '';
if ($role === 'R2') {
    $arResult = ['CONTAINER_ID' => 'role-r2-admin', 'UI_ACCESS' => roleUiAccess(100)];
    ob_start();
    require dirname(__DIR__, 2) . '/local/components/enplus/admin.board/templates/.default/template.php';
    $adminTemplate = ob_get_clean();
}
$root = dirname(__DIR__, 2);
$bookingCss = file_get_contents($root . '/local/components/enplus/booking.form/templates/.default/layout.css');
$adminCss = file_get_contents($root . '/local/components/enplus/admin.board/templates/.default/layout.css');
$adminScript = $role === 'R2'
    ? file_get_contents($root . '/local/components/enplus/admin.board/templates/.default/script.js')
    : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Role UI browser test</title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="/.artifacts/a-layout/a-layout.css">
    <link rel="stylesheet" href="/local/modules/enplus.booking/assets/domain-status.css">
    <style><?= $bookingCss . "\n" . $adminCss ?></style>
    <script>
        window.__roleRequests = [];
        window.__roleConsoleErrors = [];
        window.__r2VisibilityTrace = [];
        const originalRoleConsoleError = console.error.bind(console);
        console.error = function () {
            window.__roleConsoleErrors.push(Array.from(arguments).map(String).join(' '));
            originalRoleConsoleError.apply(null, arguments);
        };
        window.addEventListener('error', function (event) {
            window.__roleConsoleErrors.push(event.message || 'window error');
        });
        window.addEventListener('unhandledrejection', function (event) {
            window.__roleConsoleErrors.push(String(event.reason || 'unhandled rejection'));
        });
        function recordR2Visibility() {
            document.querySelectorAll('[data-role-required="R2"]').forEach(function (element) {
                if (element.getClientRects().length && getComputedStyle(element).visibility !== 'hidden') {
                    window.__r2VisibilityTrace.push(element.textContent.trim());
                }
            });
        }
        new MutationObserver(recordR2Visibility).observe(document.documentElement, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['hidden', 'style', 'class']
        });
        document.addEventListener('DOMContentLoaded', recordR2Visibility);
    </script>
    <script src="https://cdn.jsdelivr.net/npm/vue@2.6.14/dist/vue.js"></script>
</head>
<body>
<?= $bookingTemplate ?>
<?= $adminTemplate ?>
<pre id="role-result">RUNNING</pre>
<?php if ($role === 'R2'): ?>
<script>
(function () {
    function card(id, status) {
        return {
            id: id,
            status: status,
            owner_id: 10,
            owner_name: 'Владелец ' + id,
            initiator_id: 10,
            initiator_name: 'Владелец ' + id,
            date_from: '2026-12-18',
            date_to: '2026-12-18',
            return_date: '2026-12-21',
            card_qty: 1,
            created_at: '2026-12-18T09:00:00+03:00',
            updated_at: '2026-12-18T10:00:00+03:00'
        };
    }
    window.BX = {
        ready: function (callback) { callback(); },
        confirm: function () {},
        ajax: {
            runAction: function (action) {
                window.__roleRequests.push(action);
                if (action === 'enplus:booking.BookingController.adminList') {
                    return Promise.resolve({data: {
                        new: [card(101, 'new')],
                        issued: [card(201, 'issued')],
                        done: [card(301, 'closed')],
                        server_time: '2026-12-18T12:00:00+03:00'
                    }});
                }
                return Promise.reject(new Error('Unexpected action: ' + action));
            }
        }
    };
})();
</script>
<script><?= $adminScript ?></script>
<?php endif; ?>
<script>
(function () {
    function assert(condition, message) {
        if (!condition) { throw new Error(message); }
    }
    function flush() {
        return new Promise(function (resolve) { setTimeout(resolve, 30); });
    }
    window.addEventListener('load', async function () {
        const result = document.getElementById('role-result');
        try {
            await flush();
            const navigation = document.querySelector('[data-booking-navigation]');
            assert(navigation && document.querySelector('[data-booking-qty]'), 'R1 own booking controls were lost');
            <?php if ($role === 'R2'): ?>
                assert(document.querySelector('[data-booking-nsi-link]'), 'R2 NSI link is missing');
                assert(document.querySelector('[data-booking-log-link]'), 'R2 event log link is missing');
                assert(navigation.textContent.includes('Рабочее место'), 'R2 workspace link is missing');
                for (const selector of [
                    '.admin-board__issue', '.admin-board__cancel', '.admin-board__close',
                    '.admin-board__unissue', '.admin-board__unclose', '.admin-board__employee-tab'
                ]) {
                    const control = document.querySelector(selector);
                    assert(control && control.getClientRects().length, 'R2 control is missing: ' + selector);
                }
                assert(window.__roleRequests.join(',') === 'enplus:booking.BookingController.adminList',
                    'Unexpected R2 network trace: ' + window.__roleRequests.join(','));
            <?php else: ?>
                assert(!document.querySelector('[data-role-required="R2"]'), 'R2 element exists in R1 DOM');
                assert(!document.querySelector('[data-booking-nsi-link]'), 'R1 has NSI link');
                assert(!document.querySelector('[data-booking-log-link]'), 'R1 has event log link');
                assert(!document.querySelector('[data-admin-board]'), 'R1 has admin board mount');
                for (const selector of [
                    '.admin-board__issue', '.admin-board__cancel', '.admin-board__close',
                    '.admin-board__unissue', '.admin-board__unclose', '.admin-board__restore',
                    '.admin-board__employee-tab'
                ]) {
                    assert(!document.querySelector(selector), 'R1 has R2 control: ' + selector);
                }
                assert(window.__r2VisibilityTrace.length === 0,
                    'R2 visibility flash: ' + window.__r2VisibilityTrace.join(' | '));
                assert(window.__roleRequests.length === 0, 'R1 triggered protected API requests');
            <?php endif; ?>
            assert(!window.__roleRequests.some(function (action) { return action === 'enplus:auth.role'; }),
                'Server role render unexpectedly depends on auth.role');
            assert(window.__roleConsoleErrors.length === 0,
                'Console errors: ' + window.__roleConsoleErrors.join(' | '));
            result.textContent = 'ROLE UI TESTS PASSED <?= $role ?>: server menu, controls, own booking, no-flash, console errors 0';
            result.dataset.status = 'passed';
            window.__testDone = true;
        } catch (error) {
            result.textContent = 'ROLE UI TESTS FAILED <?= $role ?>: ' + error.message;
            result.dataset.status = 'failed';
            window.__testError = error.stack;
            window.__testDone = true;
        }
    });
})();
</script>
</body>
</html>
