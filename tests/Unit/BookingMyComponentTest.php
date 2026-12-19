<?php
declare(strict_types=1);

require_once __DIR__ . '/BookingMy/bootstrap.php';

use Beta\Enplus\Booking\Model\BookingTable;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\createSqliteConnection;

function resetMyComponent(int $userId): PDO
{
    $pdo = createSqliteConnection();
    global $USER;
    $USER = new CUser($userId);
    return $pdo;
}

$tests = [];
$tests['component renders current owners active items immediately'] = static function (): void {
    $pdo = resetMyComponent(10);
    BookingTable::add([
        'USER_ID' => 100, 'OWNER_ID' => 10, 'DATE_FROM' => '2026-12-17', 'DATE_TO' => '2026-12-18',
        'RETURN_DATE' => '2026-12-21', 'CARD_QTY' => 4, 'STATUS' => 'new', 'RESERVED_DATES' => '["2026-12-17","2026-12-18"]',
    ]);
    BookingTable::add([
        'USER_ID' => 11, 'OWNER_ID' => 11, 'DATE_FROM' => '2026-12-17', 'DATE_TO' => '2026-12-17',
        'RETURN_DATE' => '2026-12-18', 'CARD_QTY' => 2, 'STATUS' => 'new', 'RESERVED_DATES' => '["2026-12-17"]',
    ]);
    $component = new EnplusBookingMyComponent();

    $component->executeComponent();

    assertSame(true, $component->templateIncluded);
    assertSame(1, count($component->arResult['items']));
    assertSame(10, $component->arResult['items'][0]['owner_id']);
    assertSame(100, $component->arResult['items'][0]['initiator_id']);
};
$tests['anonymous component access is denied and logged'] = static function (): void {
    $pdo = resetMyComponent(0);
    $component = new EnplusBookingMyComponent();
    try {
        $component->executeComponent();
        throw new RuntimeException('Expected access denial');
    } catch (AccessDeniedException $exception) {
        assertSame(403, $exception->getCode());
    }
    assertSame(403, Context::getCurrent()->getResponse()->status);
    assertSame('booking.my', $pdo->query('SELECT ENDPOINT FROM b_enplus_access_log')->fetchColumn());
};
$tests['server template exposes initial JSON and visible empty state'] = static function (): void {
    define('B_PROLOG_INCLUDED', true);
    $arResult = ['CONTAINER_ID' => 'booking-my-test', 'items' => []];
    ob_start();
    require dirname(__DIR__, 2) . '/local/components/enplus/booking.my/templates/.default/template.php';
    $output = ob_get_clean();
    assertSame(true, str_contains($output, 'Мои активные брони'));
    assertSame(true, str_contains($output, 'Нет активных броней'));
    assertSame(true, str_contains($output, 'Выберите даты и количество карт'));
    assertSame(true, str_contains($output, 'data-booking-my-items'));
};

$failures = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo "PASS: {$name}\n";
    } catch (Throwable $exception) {
        $failures++;
        fwrite(STDERR, "FAIL: {$name}\n{$exception->getMessage()}\n");
    }
}
echo 'BookingMy PHP tests: ' . (count($tests) - $failures) . " passed, {$failures} failed.\n";
exit($failures === 0 ? 0 : 1);
