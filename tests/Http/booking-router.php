<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Controller\AdminController;
use Beta\Enplus\Booking\Controller\BookingController;
use Beta\Enplus\Booking\Controller\EventLogController;
use Beta\Enplus\Booking\Controller\UserController;
use Beta\Enplus\Booking\Exception\BookingValidationException;
use Beta\Enplus\Booking\Exception\InsufficientCardsException;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Engine\CurrentUser;

require_once dirname(__DIR__) . '/bootstrap.php';

function httpResponse(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/health') {
    httpResponse(200, ['status' => 'ok']);

    return;
}
$isCreate = $path === '/booking/api/v1/booking';
$isMy = $path === '/booking/api/v1/booking/my';
$isCalcDeadline = $path === '/booking/api/v1/booking/calc-deadline';
$isReset = $path === '/booking/api/v1/booking/reset';
$isUserSearch = $path === '/booking/api/v1/users/search';
$isEvents = $path === '/booking/api/v1/events';
$updateId = null;
if (preg_match('#^/booking/api/v1/booking/(\d+)$#', $path, $updateMatches) === 1) {
    $updateId = (int)$updateMatches[1];
}
$cancelId = null;
$issueId = null;
$closeId = null;
$uncloseId = null;
$unissueId = null;
$restoreId = null;
if (preg_match('#^/booking/api/v1/booking/(\d+)/cancel$#', $path, $matches) === 1) {
    $cancelId = (int)$matches[1];
} elseif (preg_match('#^/booking/api/v1/booking/(\d+)/issue$#', $path, $matches) === 1) {
    $issueId = (int)$matches[1];
} elseif (preg_match('#^/booking/api/v1/booking/(\d+)/close$#', $path, $matches) === 1) {
    $closeId = (int)$matches[1];
} elseif (preg_match('#^/booking/api/v1/booking/(\d+)/unclose$#', $path, $matches) === 1) {
    $uncloseId = (int)$matches[1];
} elseif (preg_match('#^/booking/api/v1/booking/(\d+)/unissue$#', $path, $matches) === 1) {
    $unissueId = (int)$matches[1];
} elseif (preg_match('#^/booking/api/v1/booking/(\d+)/restore$#', $path, $matches) === 1) {
    $restoreId = (int)$matches[1];
}
if (!$isCreate && !$isMy && !$isCalcDeadline && !$isReset && !$isUserSearch && !$isEvents && $updateId === null && $cancelId === null && $issueId === null && $closeId === null
    && $uncloseId === null && $unissueId === null && $restoreId === null
) {
    httpResponse(404, ['status' => 'error', 'error' => 'NOT_FOUND']);

    return;
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$methodAllowed = ($isUserSearch || $isEvents || $isMy)
    ? $method === 'GET'
    : ($updateId !== null ? $method === 'PUT' : $method === 'POST');
if (!$methodAllowed) {
    httpResponse(405, ['status' => 'error', 'error' => 'METHOD_NOT_ALLOWED']);

    return;
}

try {
    $pdo = new PDO(getenv('TEST_MYSQL_DSN'), getenv('TEST_MYSQL_USER'), getenv('TEST_MYSQL_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    Enplus\Tests\useConnection($pdo);
    $payloadText = file_get_contents('php://input') ?: '';
    $payload = trim($payloadText) === ''
        ? []
        : json_decode($payloadText, true, 512, JSON_THROW_ON_ERROR);
    $userId = (int)($_SERVER['HTTP_X_TEST_USER_ID'] ?? 0);
    UserModel::$administrators = [$userId => ($_SERVER['HTTP_X_TEST_ADMIN'] ?? '') === '1'];
    if ($isMy) {
        $controller = new BookingController();
        $controller->setCurrentUser(new CurrentUser($userId));
        $result = $controller->myListAction();
    } elseif ($isCalcDeadline || $isReset) {
        $controller = new BookingController();
        $controller->setCurrentUser(new CurrentUser($userId));
        $result = $isCalcDeadline
            ? $controller->calcDeadlineAction((string)$payload['date_from'], (string)$payload['date_to'])
            : $controller->resetAction((string)($payload['form_key'] ?? ''));
    } elseif ($isUserSearch) {
        $controller = new UserController();
        $controller->setCurrentUser(new CurrentUser($userId));
        $result = $controller->searchAction((string)($_GET['q'] ?? ''));
    } elseif ($isEvents) {
        $controller = new EventLogController();
        $controller->setCurrentUser(new CurrentUser($userId));
        $result = $controller->listAction(
            operation: $_GET['operation'] ?? null,
            entity_type: $_GET['entity_type'] ?? null,
            entity_id: $_GET['entity_id'] ?? null,
            actor_id: $_GET['actor_id'] ?? null,
            date_from: $_GET['date_from'] ?? null,
            date_to: $_GET['date_to'] ?? null,
            page: $_GET['page'] ?? 1,
            limit: $_GET['limit'] ?? 50
        );
    } elseif ($issueId !== null || $closeId !== null || $uncloseId !== null || $unissueId !== null || $restoreId !== null) {
        $controller = new AdminController();
        $controller->setCurrentUser(new CurrentUser($userId));
        $result = match (true) {
            $issueId !== null => $controller->issueAction($issueId),
            $closeId !== null => $controller->closeAction($closeId),
            $uncloseId !== null => $controller->uncloseAction($uncloseId),
            $unissueId !== null => $controller->unissueAction($unissueId),
            default => $controller->restoreAction($restoreId),
        };
    } else {
        $controller = new BookingController();
        $controller->setCurrentUser(new CurrentUser($userId));
        if ($updateId !== null) {
            $result = $controller->updateAction(
                $updateId,
                (string)($payload['date_from'] ?? ''),
                (string)($payload['date_to'] ?? ''),
                (int)($payload['card_qty'] ?? 0)
            );
        } elseif ($cancelId !== null) {
            $result = $controller->cancelAction($cancelId);
        } else {
            $result = $controller->createAction(
                (string)($payload['date_from'] ?? ''),
                (string)($payload['date_to'] ?? ''),
                (int)($payload['card_qty'] ?? 0),
                (int)($payload['owner_id'] ?? 0)
            );
        }
    }
    httpResponse(200, ['status' => 'success', 'data' => $result]);
} catch (BookingValidationException $exception) {
    httpResponse(422, [
        'status' => 'error',
        'error' => $exception->getMessage(),
        'errors' => $exception->getValidationResult()->errors,
        'warnings' => $exception->getValidationResult()->warnings,
    ]);
} catch (InsufficientCardsException $exception) {
    httpResponse(409, [
        'status' => 'error',
        'error' => 'INSUFFICIENT_CARDS',
        'date' => $exception->stockDate,
        'available' => $exception->available,
        'requested' => $exception->requested,
    ]);
} catch (AccessDeniedException $exception) {
    httpResponse(403, [
        'status' => 'error',
        'error' => 'ACCESS_DENIED',
        'errors' => [['code' => 'ACCESS_DENIED', 'message' => 'Access denied']],
    ]);
} catch (DomainException $exception) {
    $message = $exception->getMessage();
    $code = str_starts_with($message, 'WRONG_STATUS') ? 'WRONG_STATUS' : $message;
    $status = $message === 'BOOKING_LIMIT_EXCEEDED' || ($cancelId !== null && $code === 'WRONG_STATUS')
        ? 409
        : 422;
    httpResponse($status, [
        'status' => 'error',
        'error' => $code,
        'detail' => $message,
        'errors' => [['code' => $code, 'message' => $message]],
    ]);
} catch (InvalidArgumentException $exception) {
    httpResponse(400, ['status' => 'error', 'error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    httpResponse(500, ['status' => 'error', 'error' => $exception->getMessage()]);
}
