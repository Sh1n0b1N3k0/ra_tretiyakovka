<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Controller\BookingController;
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
$cancelMatches = [];
$isCancel = preg_match('#^/booking/api/v1/booking/(\d+)/cancel$#', $path, $cancelMatches) === 1;
if (!$isCreate && !$isCancel) {
    httpResponse(404, ['status' => 'error', 'error' => 'NOT_FOUND']);

    return;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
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
    $userId = (int)($_SERVER['HTTP_X_TEST_USER_ID'] ?? 0);
    UserModel::$administrators = [];
    if (($_SERVER['HTTP_X_TEST_ADMIN'] ?? '') === '1') {
        UserModel::$administrators[$userId] = true;
    }
    $payload = json_decode(file_get_contents('php://input') ?: '', true, 512, JSON_THROW_ON_ERROR);
    $controller = new BookingController();
    $controller->setCurrentUser(new CurrentUser($userId));
    if ($isCancel) {
        $result = $controller->cancelAction((int)$cancelMatches[1]);
    } else {
        $result = $controller->createAction(
            (string)($payload['date_from'] ?? ''),
            (string)($payload['date_to'] ?? ''),
            (int)($payload['card_qty'] ?? 0),
            (int)($payload['owner_id'] ?? 0)
        );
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
    $error = $exception->getMessage();
    $status = in_array($error, ['BOOKING_LIMIT_EXCEEDED', 'WRONG_STATUS'], true) ? 409 : 422;
    httpResponse($status, [
        'status' => 'error',
        'error' => $error,
        'errors' => [['code' => $error, 'message' => $error]],
    ]);
} catch (InvalidArgumentException $exception) {
    httpResponse(400, ['status' => 'error', 'error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    httpResponse(500, ['status' => 'error', 'error' => $exception->getMessage()]);
}
