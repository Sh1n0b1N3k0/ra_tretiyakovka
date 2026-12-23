<?php
declare(strict_types=1);

require_once __DIR__ . '/BookingForm/bootstrap.php';

use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Service\AvailabilityService;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\UI\Extension;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\insertStock;

class FixedBookingFormAvailabilityService extends AvailabilityService
{
    protected function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-21 12:00:00', new DateTimeZone('Europe/Moscow'));
    }
}

function assertBookingFormContains(string $needle, string $haystack): void
{
    if (!str_contains($haystack, $needle)) {
        throw new RuntimeException('Expected output to contain: ' . $needle);
    }
}

function resetBookingFormEnvironment(int $userId): PDO
{
    $pdo = createSqliteConnection();
    ServiceLocator::getInstance()->set(
        AvailabilityService::class,
        new FixedBookingFormAvailabilityService()
    );
    Extension::$loaded = [];
    $_SERVER['REMOTE_ADDR'] = '192.0.2.30';
    $_SERVER['HTTP_USER_AGENT'] = 'BookingFormComponentTest/1.0';

    global $USER;
    $USER = new CUser($userId);

    return $pdo;
}

function seedBookingFormStock(PDO $pdo): void
{
    $amounts = [7, 2, 9, 6, 5, 4, 3, 8];
    for ($day = 0; $day < 8; $day++) {
        $date = (new DateTimeImmutable('2026-12-21'))->modify("+{$day} days")->format('Y-m-d');
        insertStock($pdo, $date, 10, 10 - $amounts[$day], $amounts[$day]);
    }
    insertClosedDate($pdo, '2026-12-23');
}

$tests = [];

$tests['R1 receives the initial inclusive T+7 matrix and template without another request'] = static function (): void {
    $pdo = resetBookingFormEnvironment(200);
    seedBookingFormStock($pdo);
    $component = new EnplusBookingFormComponent();
    $component->arParams = ['QTY' => 3, 'DATE_FROM' => '2026-12-21'];

    $component->executeComponent();

    assertSame(true, $component->templateIncluded);
    assertSame(3, $component->arResult['QTY']);
    assertSame(6, $component->arResult['MAX_QTY']);
    assertSame(8, count($component->arResult['DATES']));
    assertSame('2026-12-21', $component->arResult['DATES'][0]['date']);
    assertSame('2026-12-28', $component->arResult['DATES'][7]['date']);
    assertSame('21.12.2026', $component->arResult['DATES'][0]['display_date']);
    assertSame(7, $component->arResult['DATES'][0]['available']);
    assertSame('available', $component->arResult['DATES'][0]['status']);
    assertSame('insufficient', $component->arResult['DATES'][1]['status']);
    assertSame('closed', $component->arResult['DATES'][2]['status']);
    assertSame(0, $component->arResult['DATES'][2]['available']);
    assertSame('2026-12-22', $component->arResult['RETURN_DATE_PREVIEW']);
    assertSame('Europe/Moscow', date_default_timezone_get());
    assertSame('R1', $component->arResult['UI_ACCESS']['role']);
    assertSame(true, $component->arResult['UI_ACCESS']['permissions']['booking_create']);
    assertSame(false, $component->arResult['UI_ACCESS']['permissions']['booking_issue']);
    assertSame(false, $component->arResult['UI_ACCESS']['permissions']['nsi_view']);
};

$tests['Anonymous page access returns HTTP 403 and writes an MSK access log'] = static function (): void {
    $pdo = resetBookingFormEnvironment(0);
    seedBookingFormStock($pdo);
    $component = new EnplusBookingFormComponent();

    try {
        $component->executeComponent();
        throw new RuntimeException('AccessDeniedException was not thrown');
    } catch (AccessDeniedException $exception) {
        assertSame(403, $exception->getCode());
    }

    assertSame(false, $component->templateIncluded);
    assertSame(403, Context::getCurrent()->getResponse()->status);
    $log = $pdo->query('SELECT * FROM b_enplus_access_log')->fetch(PDO::FETCH_ASSOC);
    assertSame('booking.form', $log['ENDPOINT']);
    assertSame('192.0.2.30', $log['IP']);
    assertSame('BookingFormComponentTest/1.0', $log['USER_AGENT']);
};

$tests['Invalid configured quantity falls back to one instead of bypassing L-01'] = static function (): void {
    $pdo = resetBookingFormEnvironment(200);
    seedBookingFormStock($pdo);
    $component = new EnplusBookingFormComponent();
    $component->arParams = ['QTY' => 7, 'DATE_FROM' => '2026-12-21'];

    $component->executeComponent();

    assertSame(1, $component->arResult['QTY']);
    assertSame('available', $component->arResult['DATES'][1]['status']);
};

$tests['Template renders initial cells, zero closed stock, safe JSON and Vue integration'] = static function (): void {
    define('B_PROLOG_INCLUDED', true);
    $arResult = [
        'CONTAINER_ID' => 'enplus-booking-form-test',
        'QTY' => 3,
        'MAX_QTY' => 6,
        'RETURN_DATE_PREVIEW' => '2026-12-22',
        'DATES' => [
            [
                'date' => '2026-12-21',
                'display_date' => '21.12.2026',
                'weekday' => 'Пн',
                'available' => 7,
                'status' => 'available',
            ],
            [
                'date' => '2026-12-23',
                'display_date' => '23.12.2026',
                'weekday' => '<script>',
                'available' => 0,
                'status' => 'closed',
            ],
        ],
    ];

    ob_start();
    require dirname(__DIR__, 2)
        . '/local/components/enplus/booking.form/templates/.default/template.php';
    $output = ob_get_clean();

    assertBookingFormContains('data-booking-form', $output);
    assertBookingFormContains('data-booking-form-config', $output);
    assertBookingFormContains('data-booking-qty', $output);
    assertBookingFormContains('booking-form__cell available', $output);
    assertBookingFormContains('booking-form__cell closed', $output);
    assertBookingFormContains('Осталось карт: 7', $output);
    assertBookingFormContains('Осталось карт: 0', $output);
    assertBookingFormContains('disabled', $output);
    assertBookingFormContains('\u003Cscript\u003E', $output);
    assertBookingFormContains('&lt;script&gt;', $output);
    assertSame(['ui.vue'], Extension::$loaded);
};

$tests['Edit booking prepopulates quantity and exposes immutable identity to the Vue config'] = static function (): void {
    $pdo = resetBookingFormEnvironment(200);
    seedBookingFormStock($pdo);
    $component = new EnplusBookingFormComponent();
    $component->arParams = [
        'DATE_FROM' => '2026-12-21',
        'BOOKING' => [
            'ID' => 707,
            'USER_ID' => 99,
            'OWNER_ID' => 10,
            'DATE_FROM' => '2026-12-21',
            'DATE_TO' => '2026-12-22',
            'RETURN_DATE' => '2026-12-23',
            'CARD_QTY' => 2,
            'RESERVED_DATES' => '["2026-12-21","2026-12-22"]',
        ],
    ];

    $component->executeComponent();

    assertSame(2, $component->arResult['QTY']);
    assertSame(707, $component->arResult['EDIT_BOOKING']['id']);
    assertSame(99, $component->arResult['EDIT_BOOKING']['userId']);
    assertSame(10, $component->arResult['EDIT_BOOKING']['ownerId']);
    assertSame(['2026-12-21', '2026-12-22'], $component->arResult['EDIT_BOOKING']['reservedDates']);
};

$tests['Form config exposes Option timeout, isolated form key, active limit and horizon'] = static function (): void {
    $pdo = resetBookingFormEnvironment(200);
    seedBookingFormStock($pdo);
    Option::set('enplus.booking', 'limit_form_timeout', 900);
    $pdo->exec("INSERT INTO b_enplus_booking (USER_ID, OWNER_ID, DATE_FROM, DATE_TO, RETURN_DATE, CARD_QTY, STATUS, RESERVED_DATES) VALUES (200, 200, '2026-12-21', '2026-12-21', '2026-12-22', 1, 'new', '[\"2026-12-21\"]')");
    $component = new EnplusBookingFormComponent();
    $component->arParams = ['DATE_FROM' => '2026-12-21', 'FORM_KEY' => 'user-form'];

    $component->executeComponent();

    assertSame(900, $component->arResult['FORM_TIMEOUT']);
    assertSame('user-form', $component->arResult['FORM_KEY']);
    assertSame(200, $component->arResult['USER_ID']);
    assertSame(true, $component->arResult['HAS_ACTIVE_BOOKING']);
    assertTrue(preg_match('/^\d{4}-\d{2}-\d{2}$/', $component->arResult['MAX_DATE']) === 1);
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
    "BookingForm PHP tests with Bitrix test doubles: %d passed, %d failed.\n",
    count($tests) - $failures,
    $failures
));

exit($failures === 0 ? 0 : 1);
