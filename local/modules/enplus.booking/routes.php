<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Controller\AdminController;
use Beta\Enplus\Booking\Controller\AvailabilityController;
use Beta\Enplus\Booking\Controller\BookingController;
use Beta\Enplus\Booking\Controller\EventLogController;
use Beta\Enplus\Booking\Controller\NsiController;
use Beta\Enplus\Booking\Controller\UserController;
use Bitrix\Main\Application;
use Bitrix\Main\Context;
use Bitrix\Main\Engine\AutoWire\Binder;
use Bitrix\Main\Engine\AutoWire\Parameter;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Engine\ControllerBuilder;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Engine\JsonPayload;
use Bitrix\Main\Engine\Response\AjaxJson;
use Bitrix\Main\Error;
use Bitrix\Main\ErrorCollection;
use Bitrix\Main\HttpResponse;
use Bitrix\Main\Loader;
use Bitrix\Main\Routing\Route;
use Bitrix\Main\Routing\RoutingConfigurator;
use Bitrix\Main\UI\PageNavigation;

$routeAction = static function (string $controllerClass, string $actionName): Closure {
    return static function (Route $route) use ($controllerClass, $actionName): HttpResponse {
        Loader::includeModule('enplus.booking');

        static $autoWiredRegistered = false;
        if (!$autoWiredRegistered) {
            Binder::registerGlobalAutoWiredParameter(new Parameter(
                PageNavigation::class,
                static function (): PageNavigation {
                    $pageNavigation = new PageNavigation('nav');
                    $pageNavigation->setPageSizes(range(1, 50))->initFromUri();

                    return $pageNavigation;
                }
            ));
            Binder::registerGlobalAutoWiredParameter(new Parameter(
                JsonPayload::class,
                static fn (): JsonPayload => new JsonPayload()
            ));
            Binder::registerGlobalAutoWiredParameter(new Parameter(
                CurrentUser::class,
                static fn (): CurrentUser => CurrentUser::get()
            ));
            $autoWiredRegistered = true;
        }

        $request = Context::getCurrent()->getRequest();
        $request->decodeJson();
        $pathParams = $route->getParametersValues()->getValues();
        $postParams = array_merge(
            $request->getPostList()->getValues(),
            $request->getJsonList()->getValues(),
            $pathParams
        );
        $queryParams = array_merge($request->getQueryList()->getValues(), $pathParams);

        $controller = null;
        $result = null;
        $errorCollection = new ErrorCollection();

        try {
            $controller = ControllerBuilder::build($controllerClass, [
                'scope' => Controller::SCOPE_AJAX,
                'currentUser' => CurrentUser::get(),
            ]);
            $result = $controller->run($actionName, [$postParams, $queryParams]);
            $errorCollection->add($controller->getErrors());
        } catch (Throwable $exception) {
            $errorCollection[] = new Error($exception->getMessage(), (string)$exception->getCode());
            Application::getInstance()->getExceptionHandler()->writeToLog($exception);
        }

        $contextResponse = Context::getCurrent()->getResponse();
        if ($result instanceof HttpResponse) {
            $response = $result;
        } elseif ($errorCollection->isEmpty()) {
            $response = new AjaxJson($result);
        } else {
            $response = new AjaxJson($result, AjaxJson::STATUS_ERROR, $errorCollection);
        }

        $contextResponse->copyHeadersTo($response);
        if ($contextResponse->getStatus() >= 400) {
            $response->setStatus($contextResponse->getStatus());
        }
        if ($controller instanceof Controller) {
            $controller->finalizeResponse($response);
        }

        return $response;
    };
};

$routes->prefix('booking/api/v1')->group(static function (RoutingConfigurator $routes) use ($routeAction): void {
    $routes->get('users/search', $routeAction(UserController::class, 'search'))
        ->name('enplus.booking.user.search');
    $routes->post('booking', $routeAction(BookingController::class, 'create'))
        ->name('enplus.booking.booking.create');
    $routes->post('booking/calc-deadline', $routeAction(BookingController::class, 'calcDeadline'))
        ->name('enplus.booking.booking.calc-deadline');
    $routes->post('booking/reset', $routeAction(BookingController::class, 'reset'))
        ->name('enplus.booking.booking.reset');
    $routes->get('booking/my', $routeAction(BookingController::class, 'myList'))
        ->name('enplus.booking.booking.my');
    $routes->put('booking/{id}', $routeAction(BookingController::class, 'update'))
        ->where('id', '\d+')
        ->name('enplus.booking.booking.update');
    $routes->post('booking/{id}/cancel', $routeAction(BookingController::class, 'cancel'))
        ->where('id', '\d+')
        ->name('enplus.booking.booking.cancel');
    $routes->post('booking/{id}/issue', $routeAction(AdminController::class, 'issue'))
        ->where('id', '\d+')
        ->name('enplus.booking.booking.issue');
    $routes->post('booking/{id}/close', $routeAction(AdminController::class, 'close'))
        ->where('id', '\d+')
        ->name('enplus.booking.booking.close');
    $routes->post('booking/{id}/unclose', $routeAction(AdminController::class, 'unclose'))
        ->where('id', '\d+')
        ->name('enplus.booking.booking.unclose');
    $routes->post('booking/{id}/unissue', $routeAction(AdminController::class, 'unissue'))
        ->where('id', '\d+')
        ->name('enplus.booking.booking.unissue');
    $routes->post('booking/{id}/restore', $routeAction(AdminController::class, 'restore'))
        ->where('id', '\d+')
        ->name('enplus.booking.booking.restore');
    $routes->get('availability', $routeAction(AvailabilityController::class, 'get'))
        ->name('enplus.booking.availability.get');
    $routes->get('events', $routeAction(EventLogController::class, 'list'))
        ->name('enplus.booking.eventlog.list');
    $routes->get('nsi/stock', $routeAction(NsiController::class, 'stockList'))
        ->name('enplus.booking.nsi.stock.list');
    $routes->get('nsi/stock/{date}', $routeAction(NsiController::class, 'stockGet'))
        ->where('date', '\d{4}-\d{2}-\d{2}')
        ->name('enplus.booking.nsi.stock.get');
    $routes->put('nsi/stock/{date}', $routeAction(NsiController::class, 'stockUpdate'))
        ->where('date', '\d{4}-\d{2}-\d{2}')
        ->name('enplus.booking.nsi.stock.update');
    $routes->get('nsi/settings', $routeAction(NsiController::class, 'settingsGet'))
        ->name('enplus.booking.nsi.settings.get');
    $routes->put('nsi/settings', $routeAction(NsiController::class, 'settingsUpdate'))
        ->name('enplus.booking.nsi.settings.update');
});
