<?php
declare(strict_types=1);

require __DIR__ . '/Nsi/bootstrap.php';

use Beta\Enplus\Booking\Controller\NsiController;
use Beta\Enplus\Booking\Import\IcalParser;
use Beta\Enplus\Booking\Import\JsonCalendarParser;
use Beta\Enplus\Booking\Import\UnsupportedCalendarFormatException;
use Beta\Enplus\Booking\Import\XmlCalendarParser;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Model\CardStockTable;
use Beta\Enplus\Booking\Model\ClosedDateTable;
use Beta\Enplus\Booking\Model\EventLogTable;
use Beta\Enplus\Booking\Service\NsiService;
use Beta\Enplus\Booking\Service\AvailabilityService;
use Beta\Enplus\Booking\Service\CalendarImportService;
use Beta\Enplus\Booking\Service\NotificationService;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Mail\Event;
use Bitrix\Main\Routing\RoutingConfigurator;
use Bitrix\Main\Type\DateTime;

const MODULE_ID = 'enplus.booking';

function assertSameValue(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            ($message !== '' ? $message . ': ' : '')
            . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function assertTrueValue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectException(string $class, callable $callback): Throwable
{
    try {
        $callback();
    } catch (Throwable $exception) {
        if (!$exception instanceof $class) {
            throw new RuntimeException('Expected ' . $class . ', got ' . $exception::class, 0, $exception);
        }

        return $exception;
    }

    throw new RuntimeException('Expected exception ' . $class . ' was not thrown');
}

function defaultLimits(): array
{
    return [
        'limit_max_cards' => 6,
        'limit_horizon_days' => 7,
        'limit_active_bookings' => 1,
        'limit_form_timeout' => 1800,
        'limit_deadline_hour' => 16,
        'issue_window_start' => '14:00',
        'issue_window_end' => '18:00',
        'return_deadline_hour' => 12,
        'contact_name' => '',
        'contact_email' => '',
        'backup_email' => '',
        'issue_location' => '',
        'return_location' => '',
        'vk_emails' => '[]',
        'archive_days' => 7,
    ];
}

function resetEnvironment(): void
{
    date_default_timezone_set('UTC');
    Option::reset(MODULE_ID, defaultLimits());
    CardStockTable::reset();
    ClosedDateTable::reset();
    AccessLogTable::reset();
    EventLogTable::reset();
    UserModel::$administrators = [100 => true, 200 => false];
    NotificationService::$calls = [];
    Event::reset();
    Application::getConnection()->reset();
    Context::getCurrent()->resetResponse();
    ServiceLocator::getInstance()->reset();
    ServiceLocator::getInstance()->add(NsiService::class, new NsiService());
    ServiceLocator::getInstance()->add(CalendarImportService::class, new CalendarImportService());
    ServiceLocator::getInstance()->add(XmlCalendarParser::class, new XmlCalendarParser());
    ServiceLocator::getInstance()->add(JsonCalendarParser::class, new JsonCalendarParser());
    ServiceLocator::getInstance()->add(IcalParser::class, new IcalParser());
    unset($_FILES['file']);
    $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
    $_SERVER['HTTP_USER_AGENT'] = 'NsiModuleTest/1.0';
}

function controllerFor(int $userId): NsiController
{
    $controller = new NsiController();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function seedStock(): void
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
        [
            'ID' => 2,
            'STOCK_DATE' => '2026-12-21',
            'TOTAL' => 8,
            'RESERVED' => 2,
            'AVAILABLE' => 6,
            'UPDATED_AT' => new DateTime('2026-12-16 12:00:00'),
        ],
    ]);
}

function uploadCalendarFixture(string $name): void
{
    $path = dirname(__DIR__) . '/Fixtures/Calendar/' . $name;
    $_FILES['file'] = [
        'name' => $name,
        'tmp_name' => $path,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($path),
    ];
}

$tests = [];

$tests['R2 reads a sorted stock range through the controller action'] = static function (): void {
    resetEnvironment();
    seedStock();

    $result = controllerFor(100)->stockListAction('2026-12-20', '2026-12-20');

    assertSameValue(1, count($result['items']));
    assertSameValue('2026-12-20', $result['items'][0]['date']);
    assertSameValue(10, $result['items'][0]['total']);
    assertSameValue(4, $result['items'][0]['reserved']);
    assertSameValue(6, $result['items'][0]['available']);
    assertSameValue([], AccessLogTable::all());
};

$tests['TC-1401: changing TOTAL recalculates AVAILABLE and commits once'] = static function (): void {
    resetEnvironment();
    seedStock();

    $result = controllerFor(100)->stockUpdateAction('2026-12-20', 12);

    assertSameValue(12, $result['total']);
    assertSameValue(4, $result['reserved']);
    assertSameValue(8, $result['available']);
    assertSameValue(1, Application::getConnection()->started);
    assertSameValue(1, Application::getConnection()->committed);
    assertSameValue(0, Application::getConnection()->rolledBack);
    assertSameValue('Europe/Moscow', date_default_timezone_get());
};

$tests['PUT by date creates a missing stock row with zero reserve'] = static function (): void {
    resetEnvironment();

    $result = controllerFor(100)->stockUpdateAction('2026-12-22', 6);
    $loaded = controllerFor(100)->stockGetAction('2026-12-22');

    assertSameValue(6, $result['available']);
    assertSameValue(0, $result['reserved']);
    assertSameValue($result, $loaded);
};

$tests['TC-1403: allowed TOTAL decrease sends no notifications and writes one stock event'] = static function (): void {
    resetEnvironment();
    seedStock();

    $result = controllerFor(100)->stockUpdateAction('2026-12-20', 5);

    assertSameValue(5, $result['total']);
    assertSameValue(1, $result['available']);
    assertSameValue([], NotificationService::$calls);
    $events = EventLogTable::all();
    assertSameValue(1, count($events));
    assertSameValue('stock_edit', $events[0]['OPERATION']);
    assertSameValue('stock', $events[0]['ENTITY_TYPE']);
    assertSameValue(100, $events[0]['ACTOR_ID']);
    assertSameValue('R2', $events[0]['ACTOR_ROLE']);
    assertSameValue(10, json_decode($events[0]['OLD_DATA'], true, 512, JSON_THROW_ON_ERROR)['TOTAL']);
    assertSameValue(5, json_decode($events[0]['NEW_DATA'], true, 512, JSON_THROW_ON_ERROR)['TOTAL']);
    assertSameValue('+03:00', $events[0]['TIMESTAMP']->format('P'));
    assertSameValue([], AccessLogTable::all());
};

$tests['TOTAL below RESERVED is rejected and rolled back without breaking I-05'] = static function (): void {
    resetEnvironment();
    seedStock();

    $exception = expectException(
        InvalidArgumentException::class,
        static fn() => controllerFor(100)->stockUpdateAction('2026-12-20', 3)
    );

    assertSameValue('TOTAL_BELOW_RESERVED', $exception->getMessage());
    assertSameValue(1, Application::getConnection()->rolledBack);
    assertSameValue(0, Application::getConnection()->committed);
    assertSameValue(10, CardStockTable::all()[0]['TOTAL']);
    assertSameValue(6, CardStockTable::all()[0]['AVAILABLE']);
};

$tests['R2 manages closed dates through D7 with idempotency and ASC ordering'] = static function (): void {
    resetEnvironment();
    $controller = controllerFor(100);

    $added = $controller->closeddateAddAction('2026-12-23');
    $controller->closeddateAddAction('2026-12-22');
    $duplicate = $controller->closeddateAddAction('2026-12-23');

    assertSameValue('2026-12-23', $added['date']);
    assertSameValue('manual', $added['source']);
    assertSameValue($added['id'], $duplicate['id']);
    assertSameValue(2, count(ClosedDateTable::all()));
    assertSameValue(
        ['2026-12-22', '2026-12-23'],
        array_column((new NsiService())->getClosedDates(), 'date')
    );
    assertSameValue('+03:00', ClosedDateTable::all()[0]['CREATED_AT']->format('P'));

    assertSameValue(['date' => '2026-12-23'], $controller->closeddateDeleteAction('2026-12-23'));
    assertSameValue(['date' => '2026-12-23'], $controller->closeddateDeleteAction('2026-12-23'));
    assertSameValue(['2026-12-22'], array_column((new NsiService())->getClosedDates(), 'date'));

    expectException(
        InvalidArgumentException::class,
        static fn() => $controller->closeddateAddAction('2026-02-30')
    );
};

$tests['Closed-date add and delete are immediately visible to AvailabilityService'] = static function (): void {
    resetEnvironment();
    CardStockTable::seed([
        [
            'ID' => 1,
            'STOCK_DATE' => '2026-12-23',
            'TOTAL' => 10,
            'RESERVED' => 4,
            'AVAILABLE' => 6,
            'UPDATED_AT' => new DateTime('2026-12-16 12:00:00'),
        ],
    ]);
    $controller = controllerFor(100);
    // Часы зафиксированы: иначе 23.12 после 16:00 МСК становится blocked_v01, а позже — прошедшей датой.
    $availability = new class extends AvailabilityService {
        protected function now(): \DateTimeImmutable
        {
            return new \DateTimeImmutable('2026-12-22 10:00:00', new \DateTimeZone('Europe/Moscow'));
        }
    };

    $controller->closeddateAddAction('2026-12-23');
    $closed = $availability->getMatrix(1, '2026-12-23')[0];
    assertSameValue('closed', $closed['status']);
    assertSameValue(0, $closed['available']);
    assertSameValue('V04', $closed['reason']);

    $controller->closeddateDeleteAction('2026-12-23');
    $open = $availability->getMatrix(1, '2026-12-23')[0];
    assertSameValue('available', $open['status']);
    assertSameValue(6, $open['available']);
};

$tests['R1 receives HTTP 403 and every denied action is logged with MSK time'] = static function (): void {
    resetEnvironment();
    seedStock();

    $actions = [
        static fn(NsiController $controller) => $controller->stockListAction(),
        static fn(NsiController $controller) => $controller->stockGetAction('2026-12-20'),
        static fn(NsiController $controller) => $controller->stockUpdateAction('2026-12-20', 12),
        static fn(NsiController $controller) => $controller->closeddateAddAction('2026-12-23'),
        static fn(NsiController $controller) => $controller->closeddateDeleteAction('2026-12-23'),
        static fn(NsiController $controller) => $controller->settingsGetAction(),
        static fn(NsiController $controller) => $controller->settingsUpdateAction(['limit_max_cards' => 8]),
        static fn(NsiController $controller) => $controller->vkemailUpdateAction(['r1@example.test']),
    ];

    foreach ($actions as $action) {
        $exception = expectException(
            AccessDeniedException::class,
            static fn() => $action(controllerFor(200))
        );
        assertSameValue(403, $exception->getCode());
    }

    $logs = AccessLogTable::all();
    assertSameValue(8, count($logs));
    assertSameValue(403, Context::getCurrent()->getResponse()->status);
    assertSameValue(200, $logs[0]['USER_ID']);
    assertSameValue('nsi.stock.list', $logs[0]['ENDPOINT']);
    assertSameValue('nsi.closeddate.add', $logs[3]['ENDPOINT']);
    assertSameValue('nsi.closeddate.delete', $logs[4]['ENDPOINT']);
    assertSameValue('nsi.settings.update', $logs[6]['ENDPOINT']);
    assertSameValue('nsi.vkemail.update', $logs[7]['ENDPOINT']);
    assertSameValue('192.0.2.10', $logs[0]['IP']);
    assertSameValue('NsiModuleTest/1.0', $logs[0]['USER_AGENT']);
    assertSameValue('+03:00', $logs[0]['LOG_TIME']->format('P'));
    assertSameValue(10, CardStockTable::all()[0]['TOTAL']);
};

$tests['L-01..L-07 are read from Option and updates persist all supplied values'] = static function (): void {
    resetEnvironment();
    $controller = controllerFor(100);

    assertSameValue(defaultLimits(), $controller->settingsGetAction());

    $updated = $controller->settingsUpdateAction([
        'limit_max_cards' => '8',
        'limit_horizon_days' => 10,
        'issue_window_start' => '13:30',
    ]);

    assertSameValue(8, Option::get(MODULE_ID, 'limit_max_cards'));
    assertSameValue(10, Option::get(MODULE_ID, 'limit_horizon_days'));
    assertSameValue('13:30', Option::get(MODULE_ID, 'issue_window_start'));
    assertSameValue(8, $updated['limit_max_cards']);
    assertSameValue(1800, $updated['limit_form_timeout']);
};

$tests['Invalid or unknown limits are rejected atomically'] = static function (): void {
    resetEnvironment();
    $controller = controllerFor(100);

    expectException(
        InvalidArgumentException::class,
        static fn() => $controller->settingsUpdateAction(['unknown_limit' => 1])
    );
    expectException(
        InvalidArgumentException::class,
        static fn() => $controller->settingsUpdateAction(['issue_window_start' => '19:00'])
    );
    expectException(
        InvalidArgumentException::class,
        static fn() => $controller->settingsUpdateAction(['limit_deadline_hour' => 24])
    );

    assertSameValue(defaultLimits(), Option::$values[MODULE_ID]);
};

$tests['Date ranges and values are validated'] = static function (): void {
    resetEnvironment();
    seedStock();
    $controller = controllerFor(100);

    expectException(
        InvalidArgumentException::class,
        static fn() => $controller->stockListAction('2026-12-21', '2026-12-20')
    );
    expectException(
        InvalidArgumentException::class,
        static fn() => $controller->stockUpdateAction('2026-02-30', 1)
    );
    expectException(
        InvalidArgumentException::class,
        static fn() => $controller->stockUpdateAction('2026-12-20', -1)
    );
};

$tests['R2 upload previews and applies XML with duplicate and manual-date protection'] = static function (): void {
    resetEnvironment();
    ClosedDateTable::seed([
        ['ID' => 1, 'CLOSED_DATE' => '2027-02-23', 'SOURCE' => 'manual', 'NOTE' => null],
        ['ID' => 2, 'CLOSED_DATE' => '2027-03-08', 'SOURCE' => 'manual', 'NOTE' => null],
        ['ID' => 3, 'CLOSED_DATE' => '2026-12-30', 'SOURCE' => 'manual', 'NOTE' => 'Ручная дата'],
    ]);
    uploadCalendarFixture('calendar.xml');

    $preview = controllerFor(100)->calendarUploadAction(false);
    assertSameValue(5, $preview['found']);
    assertSameValue(3, $preview['new']);
    assertSameValue(2, $preview['existing']);
    assertSameValue(3, count(ClosedDateTable::all()));

    $applied = controllerFor(100)->calendarUploadAction(true);
    assertSameValue(3, $applied['added']);
    assertSameValue(6, count(ClosedDateTable::all()));
    $repeated = controllerFor(100)->calendarUploadAction(true);
    assertSameValue(0, $repeated['added']);
    assertSameValue(6, count(ClosedDateTable::all()));
    $manual = ClosedDateTable::getRow(['filter' => ['=CLOSED_DATE' => '2026-12-30']]);
    assertSameValue('manual', $manual['SOURCE']);
    assertSameValue('Ручная дата', $manual['NOTE']);
};

$tests['R1 calendar upload is denied and logged before any import'] = static function (): void {
    resetEnvironment();
    ClosedDateTable::seed([
        ['ID' => 1, 'CLOSED_DATE' => '2026-12-30', 'SOURCE' => 'manual', 'NOTE' => null],
    ]);
    uploadCalendarFixture('calendar.xml');

    $exception = expectException(
        AccessDeniedException::class,
        static fn(): array => controllerFor(200)->calendarUploadAction(true)
    );
    assertSameValue(403, $exception->getCode());
    assertSameValue(1, count(ClosedDateTable::all()));
    assertSameValue('nsi.calendar.upload', AccessLogTable::all()[0]['ENDPOINT']);
};

$tests['TC-2002 unsupported and empty uploads leave closed dates unchanged'] = static function (): void {
    resetEnvironment();
    ClosedDateTable::seed([
        ['ID' => 1, 'CLOSED_DATE' => '2026-12-30', 'SOURCE' => 'manual', 'NOTE' => null],
    ]);

    foreach (['unsupported.txt', 'empty.xml'] as $fixture) {
        uploadCalendarFixture($fixture);
        $exception = expectException(
            UnsupportedCalendarFormatException::class,
            static fn(): array => controllerFor(100)->calendarUploadAction(true)
        );
        assertSameValue('Неподдерживаемый формат файла. Допустимы: XML, JSON, iCal', $exception->getMessage());
    }
    assertSameValue(1, count(ClosedDateTable::all()));
};

$tests['Backup email is returned, trimmed and saved with atomic validation'] = static function (): void {
    resetEnvironment();
    $controller = controllerFor(100);

    assertSameValue('', $controller->settingsGetAction()['backup_email']);
    $updated = $controller->settingsUpdateAction(['backup_email' => ' Admin@Example.com ']);
    assertSameValue('Admin@Example.com', $updated['backup_email']);
    assertSameValue('Admin@Example.com', Option::get(MODULE_ID, 'backup_email'));

    $exception = expectException(
        InvalidArgumentException::class,
        static fn(): array => $controller->settingsUpdateAction(['backup_email' => 'not-an-email'])
    );
    assertSameValue('INVALID_BACKUP_EMAIL', $exception->getMessage());
    assertSameValue('Admin@Example.com', Option::get(MODULE_ID, 'backup_email'));
};

$tests['Notification locations and contacts are configurable without invented OQ-4 defaults'] = static function (): void {
    resetEnvironment();
    $controller = controllerFor(100);
    $settings = $controller->settingsGetAction();
    assertSameValue('', $settings['contact_name']);
    assertSameValue('', $settings['contact_email']);
    assertSameValue('', $settings['issue_location']);
    assertSameValue('', $settings['return_location']);

    $updated = $controller->settingsUpdateAction([
        'contact_name' => ' Тестовый ответственный ',
        'contact_email' => ' responsible@example.test ',
        'issue_location' => ' Тестовое место выдачи ',
        'return_location' => ' Тестовое место возврата ',
    ]);
    assertSameValue('Тестовый ответственный', $updated['contact_name']);
    assertSameValue('responsible@example.test', $updated['contact_email']);
    assertSameValue('Тестовое место выдачи', $updated['issue_location']);
    assertSameValue('Тестовое место возврата', $updated['return_location']);

    $exception = expectException(
        InvalidArgumentException::class,
        static fn(): array => $controller->settingsUpdateAction(['contact_email' => 'invalid'])
    );
    assertSameValue('INVALID_CONTACT_EMAIL', $exception->getMessage());
    assertSameValue('responsible@example.test', Option::get(MODULE_ID, 'contact_email'));
};

$tests['VK email JSON is trimmed, deduplicated and validated through existing settings API'] = static function (): void {
    resetEnvironment();
    $controller = controllerFor(100);
    assertSameValue('[]', $controller->settingsGetAction()['vk_emails']);

    $updated = $controller->settingsUpdateAction([
        'vk_emails' => [' First@Example.Test ', 'second@example.test', 'FIRST@example.test', ''],
    ]);
    assertSameValue('["first@example.test","second@example.test"]', $updated['vk_emails']);
    assertSameValue(
        ['first@example.test', 'second@example.test'],
        ServiceLocator::getInstance()->get(NsiService::class)->getVkEmails()
    );

    $updated = $controller->settingsUpdateAction([
        'vk_emails' => '["third@example.test"," third@example.test "]',
    ]);
    assertSameValue('["third@example.test"]', $updated['vk_emails']);
    foreach (['not-json', '["invalid"]', '{"email":"secret@example.test"}', '[["nested@example.test"]]'] as $invalid) {
        $exception = expectException(
            InvalidArgumentException::class,
            static fn(): array => $controller->settingsUpdateAction(['vk_emails' => $invalid])
        );
        assertSameValue('INVALID_VK_EMAILS', $exception->getMessage());
    }
    assertSameValue('["third@example.test"]', Option::get(MODULE_ID, 'vk_emails'));
};

$tests['Dedicated VK email action canonicalizes full replacement and rejects partial updates atomically'] = static function (): void {
    resetEnvironment();
    $controller = controllerFor(100);
    $before = Option::$values[MODULE_ID];

    $updated = $controller->vkemailUpdateAction([
        ' First@Example.Test ', 'second@example.test', 'FIRST@example.test', '',
    ]);
    assertSameValue(['first@example.test', 'second@example.test'], $updated['emails']);
    assertSameValue('["first@example.test","second@example.test"]', $updated['vk_emails']);
    assertSameValue('["first@example.test","second@example.test"]', Option::get(MODULE_ID, 'vk_emails'));

    $snapshot = Option::$values[MODULE_ID];
    foreach ([['valid@example.test', 'invalid'], 'not-json', [['nested@example.test']], null] as $invalid) {
        $exception = expectException(
            InvalidArgumentException::class,
            static fn(): array => $controller->vkemailUpdateAction($invalid)
        );
        assertSameValue('INVALID_VK_EMAILS', $exception->getMessage());
        assertSameValue($snapshot, Option::$values[MODULE_ID]);
    }

    $removed = $controller->vkemailUpdateAction(['second@example.test']);
    assertSameValue(['second@example.test'], $removed['emails']);
    $empty = $controller->vkemailUpdateAction([]);
    assertSameValue([], $empty['emails']);
    assertSameValue('[]', Option::get(MODULE_ID, 'vk_emails'));
    assertSameValue($before['limit_max_cards'], Option::get(MODULE_ID, 'limit_max_cards'));
    assertSameValue($before['archive_days'], Option::get(MODULE_ID, 'archive_days'));
};

$tests['R2 test email uses Bitrix Event transport and returns queued state'] = static function (): void {
    resetEnvironment();
    Option::set(MODULE_ID, 'backup_email', 'backup@example.com');

    $response = controllerFor(100)->testEmailAction();

    assertSameValue('queued', $response['status']);
    assertSameValue('backup@example.com', $response['email']);
    assertSameValue(1, count(Event::$events));
    assertSameValue('ENPLUS_TEST', Event::$events[0]['EVENT_NAME']);
    assertSameValue('backup@example.com', Event::$events[0]['C_FIELDS']['EMAIL']);
    assertSameValue('backup@example.com', Event::$events[0]['C_FIELDS']['EMAIL_TO']);
};

$tests['Test email sends configured mail site and language without changing the recipient'] = static function (): void {
    resetEnvironment();
    Option::set(MODULE_ID, 'backup_email', 'backup@example.com');
    Option::set(MODULE_ID, 'mail_site_id', ' s2 ');
    Option::set(MODULE_ID, 'mail_language_id', ' en ');

    $response = controllerFor(100)->testEmailAction();

    assertSameValue('queued', $response['status']);
    assertSameValue('s2', Event::$events[0]['LID']);
    assertSameValue('en', Event::$events[0]['LANGUAGE_ID']);
    assertSameValue('backup@example.com', Event::$events[0]['C_FIELDS']['EMAIL_TO']);
};

$tests['Transport errors propagate and R1 test email is denied with AccessLog'] = static function (): void {
    resetEnvironment();
    Option::set(MODULE_ID, 'backup_email', 'backup@example.com');
    Event::$result = false;
    $exception = expectException(
        RuntimeException::class,
        static fn(): array => controllerFor(100)->testEmailAction()
    );
    assertSameValue('TEST_EMAIL_TRANSPORT_FAILED', $exception->getMessage());

    Event::reset();
    Event::$exception = new RuntimeException('SMTP unavailable');
    $transport = expectException(
        RuntimeException::class,
        static fn(): array => controllerFor(100)->testEmailAction()
    );
    assertSameValue('SMTP unavailable', $transport->getMessage());

    Event::reset();
    $denied = expectException(
        AccessDeniedException::class,
        static fn(): array => controllerFor(200)->testEmailAction()
    );
    assertSameValue(403, $denied->getCode());
    assertSameValue([], Event::$events);
    assertSameValue('nsi.testEmail', AccessLogTable::all()[0]['ENDPOINT']);
};

$tests['Archive days setting is R2, mutable and validated without partial updates'] = static function (): void {
    resetEnvironment();
    $controller = controllerFor(100);
    assertSameValue(7, $controller->settingsGetAction()['archive_days']);
    $updated = $controller->settingsUpdateAction(['archive_days' => '3']);
    assertSameValue(3, $updated['archive_days']);
    assertSameValue(3, Option::get(MODULE_ID, 'archive_days'));

    $invalid = expectException(
        InvalidArgumentException::class,
        static fn(): array => $controller->settingsUpdateAction(['archive_days' => -1])
    );
    assertSameValue('INVALID_LIMIT: archive_days', $invalid->getMessage());
    assertSameValue(3, Option::get(MODULE_ID, 'archive_days'));

    $denied = expectException(
        AccessDeniedException::class,
        static fn(): array => controllerFor(200)->settingsUpdateAction(['archive_days' => 4])
    );
    assertSameValue(403, $denied->getCode());
    assertSameValue(3, Option::get(MODULE_ID, 'archive_days'));
};

$tests['REST and AJAX actions are registered with the required routes and filters'] = static function (): void {
    $root = dirname(__DIR__, 2);
    $routes = new RoutingConfigurator();
    $register = require $root . '/local/routes/web.php';
    $register($routes);

    assertSameValue(19, count($routes->routes));
    assertSameValue('GET', $routes->namedRoutes['enplus.booking.nsi.stock.list']->method);
    assertSameValue('/booking/api/v1/nsi/stock', $routes->namedRoutes['enplus.booking.nsi.stock.list']->uri);
    assertSameValue('PUT', $routes->namedRoutes['enplus.booking.nsi.stock.update']->method);
    assertSameValue(
        '/booking/api/v1/nsi/stock/{date}',
        $routes->namedRoutes['enplus.booking.nsi.stock.update']->uri
    );
    assertSameValue(
        '\d{4}-\d{2}-\d{2}',
        $routes->namedRoutes['enplus.booking.nsi.stock.update']->conditions['date']
    );

    foreach ($routes->routes as $route) {
        [$controllerClass, $actionName] = $route->controllerTarget();
        assertTrueValue(
            method_exists($controllerClass, $actionName . 'Action'),
            'Missing controller action for ' . $route->name
        );
    }

    $actions = controllerFor(100)->configureActions();
    assertSameValue(
        [
            'stockList',
            'stockGet',
            'stockUpdate',
            'closeddateAdd',
            'closeddateDelete',
            'settingsGet',
            'settingsUpdate',
            'vkemailUpdate',
            'testEmail',
            'calendarUpload',
        ],
        array_keys($actions)
    );
    assertSameValue(['POST'], $actions['testEmail']['prefilters'][2]->methods);
    assertSameValue('Bitrix\Main\Engine\ActionFilter\Csrf', $actions['testEmail']['prefilters'][3]::class);
};

$tests['Bitrix default options expose the L-01..L-07 values'] = static function (): void {
    $root = dirname(__DIR__, 2);
    require $root . '/local/modules/enplus.booking/default_option.php';

    assertSameValue(defaultLimits(), array_intersect_key($enplus_booking_default_option, defaultLimits()));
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
    "Module tests with Bitrix test doubles: %d passed, %d failed.\n",
    count($tests) - $failures,
    $failures
));

exit($failures === 0 ? 0 : 1);
