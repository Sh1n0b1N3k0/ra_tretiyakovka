<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Controller\Filter\Access;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Event;
use function Enplus\Tests\Unit\accessMiddlewareMatrix;
use function Enplus\Tests\Unit\resetAccessMiddleware;

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Unit/AccessMiddlewareTest.php';

function accessHttpResponse(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/health') {
    accessHttpResponse(200, ['status' => 'ok']);
    return;
}
if ($path !== '/access') {
    accessHttpResponse(404, ['status' => 'error', 'error' => 'NOT_FOUND']);
    return;
}

$endpoint = (string)($_GET['endpoint'] ?? '');
$case = null;
foreach (accessMiddlewareMatrix() as $candidate) {
    if ($candidate['endpoint'] === $endpoint) {
        $case = $candidate;
        break;
    }
}
if ($case === null) {
    accessHttpResponse(404, ['status' => 'error', 'error' => 'UNKNOWN_ENDPOINT']);
    return;
}

$clientIp = (string)($_SERVER['HTTP_X_TEST_IP'] ?? '203.0.113.140');
$clientUserAgent = (string)($_SERVER['HTTP_USER_AGENT'] ?? 'AccessMiddlewareHttpTest/1.0');
resetAccessMiddleware();
$_SERVER['REMOTE_ADDR'] = $clientIp;
$_SERVER['HTTP_USER_AGENT'] = $clientUserAgent;
$userId = (int)($_GET['user'] ?? 0);
$controllerClass = $case['controller'];
$controller = new $controllerClass();
$controller->setCurrentUser(new CurrentUser($userId));

try {
    $filters = $controller->configureActions()[$case['action']]['prefilters'];
    foreach ($filters as $filter) {
        if ($filter instanceof Access) {
            $filter->onBeforeAction(new Event());
        }
    }
    accessHttpResponse(200, [
        'status' => 'success',
        'data' => ['action_reached' => true],
        'access_log' => [],
    ]);
} catch (AccessDeniedException) {
    $logs = Bitrix\Main\Application::getConnection()->getPdo()
        ->query('SELECT * FROM b_enplus_access_log')->fetchAll();
    accessHttpResponse(403, [
        'status' => 'error',
        'error' => 'ACCESS_DENIED',
        'data' => ['action_reached' => false],
        'access_log' => $logs,
    ]);
} catch (Throwable $exception) {
    accessHttpResponse(500, ['status' => 'error', 'error' => $exception->getMessage()]);
}
