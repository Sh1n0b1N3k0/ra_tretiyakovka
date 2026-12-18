<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Controller\AdminController;
use Beta\Enplus\Booking\Controller\AvailabilityController;
use Beta\Enplus\Booking\Controller\BookingController;
use Beta\Enplus\Booking\Controller\EventLogController;
use Beta\Enplus\Booking\Controller\NsiController;
use Beta\Enplus\Booking\Controller\UserController;
use Bitrix\Main\Routing\RoutingConfigurator;

$routes->prefix('booking/api/v1')->group(static function (RoutingConfigurator $routes): void {
    $routes->get('/users/search', [UserController::class, 'search'])
        ->name('enplus.booking.user.search');
    $routes->post('/booking', [BookingController::class, 'create'])
        ->name('enplus.booking.booking.create');
    $routes->post('/booking/calc-deadline', [BookingController::class, 'calcDeadline'])
        ->name('enplus.booking.booking.calc-deadline');
    $routes->post('/booking/reset', [BookingController::class, 'reset'])
        ->name('enplus.booking.booking.reset');
    $routes->get('/booking/my', [BookingController::class, 'myList'])
        ->name('enplus.booking.booking.my');
    $routes->put('/booking/{id}', [BookingController::class, 'update'])
        ->where('id', '\d+')
        ->name('enplus.booking.booking.update');
    $routes->post('/booking/{id}/cancel', [BookingController::class, 'cancel'])
        ->where('id', '\d+')
        ->name('enplus.booking.booking.cancel');
    $routes->post('/booking/{id}/issue', [AdminController::class, 'issue'])
        ->where('id', '\d+')
        ->name('enplus.booking.booking.issue');
    $routes->post('/booking/{id}/close', [AdminController::class, 'close'])
        ->where('id', '\d+')
        ->name('enplus.booking.booking.close');
    $routes->post('/booking/{id}/unclose', [AdminController::class, 'unclose'])
        ->where('id', '\d+')
        ->name('enplus.booking.booking.unclose');
    $routes->post('/booking/{id}/unissue', [AdminController::class, 'unissue'])
        ->where('id', '\d+')
        ->name('enplus.booking.booking.unissue');
    $routes->post('/booking/{id}/restore', [AdminController::class, 'restore'])
        ->where('id', '\d+')
        ->name('enplus.booking.booking.restore');
    $routes->get('/availability', [AvailabilityController::class, 'get'])
        ->name('enplus.booking.availability.get');
    $routes->get('/events', [EventLogController::class, 'list'])
        ->name('enplus.booking.eventlog.list');
    $routes->get('/nsi/stock', [NsiController::class, 'stockList'])
        ->name('enplus.booking.nsi.stock.list');
    $routes->get('/nsi/stock/{date}', [NsiController::class, 'stockGet'])
        ->where('date', '\d{4}-\d{2}-\d{2}')
        ->name('enplus.booking.nsi.stock.get');
    $routes->put('/nsi/stock/{date}', [NsiController::class, 'stockUpdate'])
        ->where('date', '\d{4}-\d{2}-\d{2}')
        ->name('enplus.booking.nsi.stock.update');
    $routes->get('/nsi/settings', [NsiController::class, 'settingsGet'])
        ->name('enplus.booking.nsi.settings.get');
    $routes->put('/nsi/settings', [NsiController::class, 'settingsUpdate'])
        ->name('enplus.booking.nsi.settings.update');
});
