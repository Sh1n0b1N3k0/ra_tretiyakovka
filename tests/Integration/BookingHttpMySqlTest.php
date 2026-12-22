<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use Beta\Enplus\Booking\Service\AdminBoardService;

use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\insertStock;
use function Enplus\Tests\insertClosedDate;
use function Enplus\Tests\Unit\nextBookingDate;
use function Enplus\Tests\Unit\updateDatePair;
use function Enplus\Tests\Unit\addMyBooking;
use function Enplus\Tests\Unit\seedIssuedCloseFixture;
use function Enplus\Tests\Unit\addEmployee;
use function Enplus\Tests\Unit\assertOnlyRestoreStatusChanged;
use function Enplus\Tests\Unit\restoreBookingFixture;
use function Enplus\Tests\Unit\restoreState;
use function Enplus\Tests\Unit\seedRestoreStock;
use function Enplus\Tests\Unit\seedEventLogListFixtures;

function startBookingHttpServer(): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    assertTrue($socket !== false, "Could not allocate HTTP port: {$errorMessage}");
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int)substr($name, strrpos($name, ':') + 1);
    $root = dirname(__DIR__, 2);
    $environment = array_merge(getenv(), ['PHP_CLI_SERVER_WORKERS' => '20']);
    $process = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:{$port}", $root . '/tests/Http/booking-router.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root,
        $environment
    );
    assertTrue(is_resource($process), 'Could not start HTTP test server');
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $base = "http://127.0.0.1:{$port}";

    $ready = false;
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $context = stream_context_create(['http' => ['timeout' => 0.1]]);
        if (@file_get_contents($base . '/health', false, $context) !== false) {
            $ready = true;
            break;
        }
        usleep(50000);
    }
    if (!$ready) {
        proc_terminate($process);
        proc_close($process);
        throw new \RuntimeException('HTTP test server did not become ready');
    }

    return [$process, $pipes, $base];
}

function stopBookingHttpServer(mixed $process, array $pipes): string
{
    proc_terminate($process);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    return $output;
}

function postBooking(string $base, int $userId, array $payload, bool $admin = false): array
{
    $handle = curl_init($base . '/booking/api/v1/booking');
    $headers = ['Content-Type: application/json', 'X-Test-User-Id: ' . $userId];
    if ($admin) {
        $headers[] = 'X-Test-Admin: 1';
    }
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    assertTrue(is_string($body), "HTTP request failed: {$error}");

    return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
}

function getUserSearch(string $base, int $userId, string $query, bool $admin = false): array
{
    $handle = curl_init($base . '/booking/api/v1/users/search?q=' . rawurlencode($query));
    $headers = ['X-Test-User-Id: ' . $userId];
    if ($admin) {
        $headers[] = 'X-Test-Admin: 1';
    }
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    assertTrue(is_string($body), "User search request failed: {$error}");

    return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
}

function getEventLog(string $base, int $userId, array $query = [], bool $admin = false): array
{
    $url = $base . '/booking/api/v1/events';
    if ($query !== []) {
        $url .= '?' . http_build_query($query);
    }
    $headers = ['X-Test-User-Id: ' . $userId];
    if ($admin) {
        $headers[] = 'X-Test-Admin: 1';
    }
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    assertTrue(is_string($body), "Event log request failed: {$error}");

    return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
}

function getMyList(string $base, int $userId): array
{
    $handle = curl_init($base . '/booking/api/v1/booking/my');
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['X-Test-User-Id: ' . $userId],
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    assertTrue(is_string($body));

    return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
}

function postFormEndpoint(string $base, int $userId, string $path, array $payload): array
{
    $handle = curl_init($base . $path);
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Test-User-Id: ' . $userId],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    assertTrue(is_string($body));

    return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
}

function putBookingUpdate(string $base, int $userId, int $bookingId, array $payload, bool $admin = false): array
{
    $handle = curl_init($base . "/booking/api/v1/booking/{$bookingId}");
    $headers = ['Content-Type: application/json', 'X-Test-User-Id: ' . $userId];
    if ($admin) {
        $headers[] = 'X-Test-Admin: 1';
    }
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => 'PUT',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    assertTrue(is_string($body), "HTTP update failed: {$error}");

    return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
}

function postBookingAction(string $base, int $userId, int $bookingId, string $action, bool $admin): array
{
    $handle = curl_init($base . "/booking/api/v1/booking/{$bookingId}/{$action}");
    $headers = ['Content-Type: application/json', 'X-Test-User-Id: ' . $userId];
    if ($admin) {
        $headers[] = 'X-Test-Admin: 1';
    }
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => '{}',
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    assertTrue(is_string($body), "HTTP {$action} request failed: {$error}");

    return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
}

function postBookingCancel(string $base, int $userId, int $bookingId, bool $admin = false): array
{
    return postBookingAction($base, $userId, $bookingId, 'cancel', $admin);
}

function postIssue(string $base, int $userId, int $bookingId, bool $admin = false): array
{
    return postBookingAction($base, $userId, $bookingId, 'issue', $admin);
}

function postUnissue(string $base, int $userId, int $bookingId, bool $admin = false): array
{
    return postBookingAction($base, $userId, $bookingId, 'unissue', $admin);
}

function postClose(string $base, int $userId, int $bookingId, bool $admin = false): array
{
    return postBookingAction($base, $userId, $bookingId, 'close', $admin);
}

function postUnclose(string $base, int $userId, int $bookingId, bool $admin = false): array
{
    return postBookingAction($base, $userId, $bookingId, 'unclose', $admin);
}

function postRestore(string $base, int $userId, int $bookingId, bool $admin = false): array
{
    return postBookingAction($base, $userId, $bookingId, 'restore', $admin);
}

function postConcurrentBookings(string $base, string $date): array
{
    $multi = curl_multi_init();
    $handles = [];
    for ($userId = 1001; $userId <= 1100; $userId++) {
        $handle = curl_init($base . '/booking/api/v1/booking');
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Test-User-Id: ' . $userId],
            CURLOPT_POSTFIELDS => json_encode([
                'date_from' => $date,
                'date_to' => $date,
                'card_qty' => 1,
            ], JSON_THROW_ON_ERROR),
        ]);
        $handles[$userId] = $handle;
        curl_multi_add_handle($multi, $handle);
    }

    $started = hrtime(true);
    do {
        $status = curl_multi_exec($multi, $running);
        if ($running && curl_multi_select($multi, 1.0) === -1) {
            usleep(1000);
        }
    } while ($running && $status === CURLM_OK);

    $responses = [];
    foreach ($handles as $userId => $handle) {
        $body = curl_multi_getcontent($handle);
        $error = curl_error($handle);
        assertTrue(is_string($body) && $body !== '', "Concurrent user {$userId} failed: {$error}");
        $responses[] = [
            'status' => curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
            'body' => json_decode($body, true, 512, JSON_THROW_ON_ERROR),
        ];
        curl_multi_remove_handle($multi, $handle);
        curl_close($handle);
    }
    curl_multi_close($multi);
    $duration = (hrtime(true) - $started) / 1_000_000;

    return [$responses, $duration];
}

function runBookingHttpIntegrationTests(): int
{
    $pdo = createMysqlConnection();
    [$process, $pipes, $base] = startBookingHttpServer();

    try {
        $tests = [
            'real HTTP POST returns contract and expected errors' => static function () use ($pdo, $base): void {
                resetMysqlSchema($pdo);
                $date = nextBookingDate();
                insertStock($pdo, $date, 10, 0, 10);

                [$createdStatus, $created] = postBooking($base, 10, [
                    'date_from' => $date,
                    'date_to' => $date,
                    'card_qty' => 2,
                ]);
                assertSame(200, $createdStatus);
                assertSame('success', $created['status']);
                assertSame('new', $created['data']['status']);
                assertSame([$date], $created['data']['reservedDates']);
                assertTrue($created['data']['bookingId'] > 0);

                [$activeStatus, $active] = postBooking($base, 10, [
                    'date_from' => $date,
                    'date_to' => $date,
                    'card_qty' => 1,
                ]);
                assertSame(200, $activeStatus);
                assertSame('BOOKING_LIMIT_EXCEEDED', $active['error']);

                $outside = (new \DateTimeImmutable('today', new \DateTimeZone('Europe/Moscow')))
                    ->modify('+8 days')->format('Y-m-d');
                [$horizonStatus, $horizon] = postBooking($base, 11, [
                    'date_from' => $outside,
                    'date_to' => $outside,
                    'card_qty' => 1,
                ]);
                assertSame(200, $horizonStatus);
                assertSame('DATE_OUT_OF_HORIZON', $horizon['error']);
                assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_booking')->fetchColumn());
            },
            'cancel HTTP endpoint enforces R1/R2 ownership, releases once and rejects repeats' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $date = nextBookingDate();
                insertStock($pdo, $date, 10, 0, 10);
                [, $created] = postBooking($base, 10, [
                    'date_from' => $date,
                    'date_to' => $date,
                    'card_qty' => 4,
                ]);
                $bookingId = (int)$created['data']['bookingId'];

                [$foreignStatus, $foreign] = postBookingCancel($base, 20, $bookingId);
                assertSame(403, $foreignStatus);
                assertSame('ACCESS_DENIED', $foreign['errors'][0]['code']);
                assertSame(1, (int)$pdo->query(
                    "SELECT COUNT(*) FROM b_enplus_access_log WHERE ENDPOINT = 'booking.cancel'"
                )->fetchColumn());

                [$cancelStatus, $cancelled] = postBookingCancel($base, 10, $bookingId);
                assertSame(200, $cancelStatus);
                assertSame('cancelled', $cancelled['data']['status']);
                $stock = $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch();
                assertSame(0, (int)$stock['RESERVED']);
                assertSame(10, (int)$stock['AVAILABLE']);

                [$repeatStatus, $repeat] = postBookingCancel($base, 10, $bookingId);
                assertSame(200, $repeatStatus);
                assertSame('WRONG_STATUS', $repeat['errors'][0]['code']);
                $afterRepeat = $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch();
                assertSame($stock, $afterRepeat);

                [, $other] = postBooking($base, 11, [
                    'date_from' => $date,
                    'date_to' => $date,
                    'card_qty' => 2,
                ]);
                [$adminStatus] = postBookingCancel($base, 100, (int)$other['data']['bookingId'], true);
                assertSame(200, $adminStatus);
                $stock = $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch();
                assertSame(0, (int)$stock['RESERVED']);
                assertSame(10, (int)$stock['AVAILABLE']);
            },
            'issued cancel HTTP request returns WRONG_STATUS and preserves every stock column' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $date = nextBookingDate();
                insertStock($pdo, $date, 8, 0, 8);
                [, $created] = postBooking($base, 10, [
                    'date_from' => $date,
                    'date_to' => $date,
                    'card_qty' => 2,
                ]);
                $bookingId = (int)$created['data']['bookingId'];
                $statement = $pdo->prepare('UPDATE b_enplus_booking SET STATUS = \'issued\' WHERE ID = ?');
                $statement->execute([$bookingId]);
                $before = $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch();

                [$status, $response] = postBookingCancel($base, 10, $bookingId);

                assertSame(200, $status);
                assertSame('WRONG_STATUS', $response['errors'][0]['code']);
                assertSame('issued', $pdo->query(
                    'SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId
                )->fetchColumn());
                assertSame($before, $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch());
            },
            'real HTTP issue enforces R2, MSK, WRONG_STATUS and stock preservation' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $date = nextBookingDate();
                insertStock($pdo, $date, 10, 0, 10);
                [$createdStatus, $created] = postBooking($base, 10, [
                    'date_from' => $date,
                    'date_to' => $date,
                    'card_qty' => 2,
                ]);
                assertSame(200, $createdStatus);
                $bookingId = $created['data']['bookingId'];
                $stockBefore = $pdo->query('SELECT * FROM b_enplus_card_stock WHERE STOCK_DATE = ' .
                    $pdo->quote($date))->fetch();

                [$deniedStatus, $denied] = postIssue($base, 200, $bookingId);
                assertSame(403, $deniedStatus);
                assertSame('ACCESS_DENIED', $denied['error']);
                assertSame('new', $pdo->query('SELECT STATUS FROM b_enplus_booking WHERE ID = ' . $bookingId)
                    ->fetchColumn());
                $log = $pdo->query('SELECT * FROM b_enplus_access_log WHERE ENDPOINT = \'admin.issue\'')->fetch();
                assertSame(200, (int)$log['USER_ID']);

                $before = time();
                [$issuedStatus, $issued] = postIssue($base, 100, $bookingId, true);
                assertSame(200, $issuedStatus);
                assertSame('issued', $issued['data']['status']);
                $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                assertSame('issued', $booking['STATUS']);
                $issuedAt = new \DateTimeImmutable($booking['ISSUED_AT'], new \DateTimeZone('Europe/Moscow'));
                assertTrue($issuedAt->getTimestamp() >= $before - 2 && $issuedAt->getTimestamp() <= time() + 2);
                $stockAfter = $pdo->query('SELECT * FROM b_enplus_card_stock WHERE STOCK_DATE = ' .
                    $pdo->quote($date))->fetch();
                assertSame($stockBefore['TOTAL'], $stockAfter['TOTAL']);
                assertSame($stockBefore['RESERVED'], $stockAfter['RESERVED']);
                assertSame($stockBefore['AVAILABLE'], $stockAfter['AVAILABLE']);
                assertSame(
                    (int)$stockAfter['TOTAL'] - (int)$stockAfter['RESERVED'],
                    (int)$stockAfter['AVAILABLE']
                );

                [$wrongStatusHttp, $wrongStatus] = postIssue($base, 100, $bookingId, true);
                assertSame(200, $wrongStatusHttp);
                assertSame('WRONG_STATUS', $wrongStatus['error']);
                $afterRepeat = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                assertSame($booking['ISSUED_AT'], $afterRepeat['ISSUED_AT']);
                assertSame(1, (int)$pdo->query(
                    'SELECT COUNT(*) FROM b_enplus_access_log WHERE ENDPOINT = \'admin.issue\''
                )->fetchColumn());
            },
            'real HTTP unissue enforces R2, preserves stock and rejects repeat with WRONG_STATUS' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $date = nextBookingDate();
                insertStock($pdo, $date, 10, 0, 10);
                [, $created] = postBooking($base, 10, [
                    'date_from' => $date,
                    'date_to' => $date,
                    'card_qty' => 4,
                ]);
                $bookingId = (int)$created['data']['bookingId'];
                [$issuedStatus] = postIssue($base, 100, $bookingId, true);
                assertSame(200, $issuedStatus);
                $beforeBooking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                $beforeStock = $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch();

                [$deniedStatus, $denied] = postUnissue($base, 200, $bookingId);
                assertSame(403, $deniedStatus);
                assertSame('ACCESS_DENIED', $denied['error']);
                assertSame(1, (int)$pdo->query(
                    "SELECT COUNT(*) FROM b_enplus_access_log WHERE ENDPOINT = 'admin.unissue'"
                )->fetchColumn());
                assertSame($beforeStock, $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch());

                [$status, $response] = postUnissue($base, 100, $bookingId, true);
                assertSame(200, $status);
                assertSame('new', $response['data']['status']);
                $afterBooking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                assertSame('new', $afterBooking['STATUS']);
                assertTrue($afterBooking['ISSUED_AT'] === null);
                foreach (['USER_ID', 'OWNER_ID', 'DATE_FROM', 'DATE_TO', 'RETURN_DATE', 'CARD_QTY', 'RESERVED_DATES'] as $field) {
                    assertSame($beforeBooking[$field], $afterBooking[$field], $field);
                }
                assertSame($beforeStock, $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch());

                [$repeatStatus, $repeat] = postUnissue($base, 100, $bookingId, true);
                assertSame(200, $repeatStatus);
                assertSame('WRONG_STATUS', $repeat['error']);
                assertSame($afterBooking, $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch());
                assertSame($beforeStock, $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch());
            },
            'real HTTP close releases all dates, denies R1 and prevents double release' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $bookingId = seedIssuedCloseFixture($pdo);
                $before = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();

                [$deniedStatus, $denied] = postClose($base, 200, $bookingId);
                assertSame(403, $deniedStatus);
                assertSame('ACCESS_DENIED', $denied['error']);
                assertSame($before, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
                $log = $pdo->query('SELECT * FROM b_enplus_access_log WHERE ENDPOINT = \'admin.close\'')->fetch();
                assertSame(200, (int)$log['USER_ID']);

                $beforeTime = time();
                [$closedStatus, $closed] = postClose($base, 100, $bookingId, true);
                assertSame(200, $closedStatus);
                assertSame('closed', $closed['data']['status']);
                $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                assertSame('closed', $booking['STATUS']);
                $returnedAt = new \DateTimeImmutable($booking['RETURNED_AT'], new \DateTimeZone('Europe/Moscow'));
                assertTrue($returnedAt->getTimestamp() >= $beforeTime - 2);
                assertTrue($returnedAt->getTimestamp() <= time() + 2);
                foreach (['2026-12-17', '2026-12-18'] as $date) {
                    $stock = $pdo->query('SELECT * FROM b_enplus_card_stock WHERE STOCK_DATE = ' .
                        $pdo->quote($date))->fetch();
                    assertSame(0, (int)$stock['RESERVED']);
                    assertSame(10, (int)$stock['AVAILABLE']);
                    assertSame(10, (int)$stock['TOTAL']);
                }

                [$repeatStatus, $repeat] = postClose($base, 100, $bookingId, true);
                assertSame(200, $repeatStatus);
                assertSame('WRONG_STATUS', $repeat['error']);
                $afterRepeat = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                assertSame($booking['RETURNED_AT'], $afterRepeat['RETURNED_AT']);
                assertSame(0, (int)$pdo->query(
                    'SELECT SUM(RESERVED) FROM b_enplus_card_stock'
                )->fetchColumn());
            },
            'real HTTP second-date failure rolls back earlier release and booking state' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $bookingId = seedIssuedCloseFixture($pdo);
                $before = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
                $pdo->exec(
                    "CREATE TRIGGER enplus_fail_close BEFORE UPDATE ON b_enplus_card_stock FOR EACH ROW " .
                    "IF OLD.STOCK_DATE = '2026-12-18' THEN " .
                    "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced close failure'; END IF"
                );

                [$status] = postClose($base, 100, $bookingId, true);

                assertSame(500, $status);
                $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                assertSame('issued', $booking['STATUS']);
                assertTrue(empty($booking['RETURNED_AT']));
                assertSame($before, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
            },
            'real HTTP unclose enforces R2, restores reserve once and rejects repeat' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $bookingId = seedIssuedCloseFixture($pdo);
                [$closedStatus] = postClose($base, 100, $bookingId, true);
                assertSame(200, $closedStatus);
                $beforeBooking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                $beforeStock = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();

                [$deniedStatus, $denied] = postUnclose($base, 200, $bookingId);
                assertSame(403, $deniedStatus);
                assertSame('ACCESS_DENIED', $denied['error']);
                assertSame(1, (int)$pdo->query(
                    "SELECT COUNT(*) FROM b_enplus_access_log WHERE ENDPOINT = 'admin.unclose'"
                )->fetchColumn());
                assertSame($beforeStock, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());

                [$status, $response] = postUnclose($base, 100, $bookingId, true);
                assertSame(200, $status);
                assertSame('issued', $response['data']['status']);
                $afterBooking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                assertSame('issued', $afterBooking['STATUS']);
                assertTrue($afterBooking['RETURNED_AT'] === null);
                foreach (['USER_ID', 'OWNER_ID', 'DATE_FROM', 'DATE_TO', 'RETURN_DATE', 'CARD_QTY', 'ISSUED_AT'] as $field) {
                    assertSame($beforeBooking[$field], $afterBooking[$field], $field);
                }
                $afterStock = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();
                foreach ($afterStock as $stock) {
                    assertSame(4, (int)$stock['RESERVED']);
                    assertSame(6, (int)$stock['AVAILABLE']);
                }

                [$repeatStatus, $repeat] = postUnclose($base, 100, $bookingId, true);
                assertSame(200, $repeatStatus);
                assertSame('WRONG_STATUS', $repeat['error']);
                assertSame($afterBooking, $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch());
                assertSame($afterStock, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
            },
            'cancelled HTTP unclose returns OPERATION_NOT_ALLOWED without restoring reserve' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $date = nextBookingDate();
                insertStock($pdo, $date, 10, 0, 10);
                [, $created] = postBooking($base, 10, [
                    'date_from' => $date,
                    'date_to' => $date,
                    'card_qty' => 2,
                ]);
                $bookingId = (int)$created['data']['bookingId'];
                [$cancelStatus] = postBookingCancel($base, 10, $bookingId);
                assertSame(200, $cancelStatus);
                $beforeBooking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                $beforeStock = $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch();

                [$status, $response] = postUnclose($base, 100, $bookingId, true);

                assertSame(200, $status);
                assertSame('OPERATION_NOT_ALLOWED', $response['error']);
                assertSame($beforeBooking, $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch());
                assertSame($beforeStock, $pdo->query('SELECT * FROM b_enplus_card_stock')->fetch());
            },
            'HTTP unclose shortage rolls back every date and keeps closed status' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $bookingId = seedIssuedCloseFixture($pdo);
                [$closedStatus] = postClose($base, 100, $bookingId, true);
                assertSame(200, $closedStatus);
                $pdo->exec("UPDATE b_enplus_card_stock SET RESERVED = 7, AVAILABLE = 3 WHERE STOCK_DATE = '2026-12-18'");
                $beforeBooking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                $beforeStock = $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll();

                [$status, $response] = postUnclose($base, 100, $bookingId, true);

                assertSame(200, $status);
                assertSame('INSUFFICIENT_CARDS', $response['error']);
                assertSame($beforeBooking, $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch());
                assertSame($beforeStock, $pdo->query('SELECT * FROM b_enplus_card_stock ORDER BY STOCK_DATE')->fetchAll());
            },
            'real HTTP restore enforces R2, changes only status and rejects repeat without stock writes' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $dates = ['2026-12-01', '2026-12-02'];
                seedRestoreStock($pdo, $dates);
                $bookingId = restoreBookingFixture($pdo);
                $before = restoreState($pdo, $bookingId);

                [$deniedStatus, $denied] = postRestore($base, 200, $bookingId);
                assertSame(403, $deniedStatus);
                assertSame('ACCESS_DENIED', $denied['error']);
                assertSame($before, restoreState($pdo, $bookingId));
                assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_event_log')->fetchColumn());
                assertSame(1, (int)$pdo->query(
                    "SELECT COUNT(*) FROM b_enplus_access_log WHERE ENDPOINT = 'admin.restore'"
                )->fetchColumn());

                [$status, $response] = postRestore($base, 100, $bookingId, true);
                assertSame(200, $status);
                assertSame(['bookingId' => $bookingId, 'status' => 'new'], $response['data']);
                $after = restoreState($pdo, $bookingId);
                assertOnlyRestoreStatusChanged($before, $after, true);
                $event = $pdo->query('SELECT * FROM b_enplus_event_log')->fetch();
                assertSame('restore', $event['OPERATION']);
                assertSame(100, (int)$event['ACTOR_ID']);
                assertSame('R2', $event['ACTOR_ROLE']);
                assertSame(0, (int)$pdo->query(
                    'SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE <> TOTAL - RESERVED OR AVAILABLE < 0'
                )->fetchColumn());

                [$repeatStatus, $repeat] = postRestore($base, 100, $bookingId, true);
                assertSame(200, $repeatStatus);
                assertSame('WRONG_STATUS', $repeat['error']);
                assertSame($after, restoreState($pdo, $bookingId));
                assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_event_log')->fetchColumn());
                assertSame(1, (int)$pdo->query(
                    "SELECT COUNT(*) FROM b_enplus_access_log WHERE ENDPOINT = 'admin.restore'"
                )->fetchColumn());
            },
            'real HTTP events enforces R2, deterministic pages, filters, JSON and validation' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $ids = seedEventLogListFixtures();

                [$deniedStatus, $denied] = getEventLog($base, 200);
                assertSame(403, $deniedStatus);
                assertSame('ACCESS_DENIED', $denied['error']);
                assertSame(1, (int)$pdo->query(
                    "SELECT COUNT(*) FROM b_enplus_access_log WHERE ENDPOINT = 'eventlog.list'"
                )->fetchColumn());

                [$firstStatus, $first] = getEventLog($base, 100, ['page' => 1, 'limit' => 3], true);
                assertSame(200, $firstStatus);
                assertSame('success', $first['status']);
                assertSame([
                    $ids['restore'], $ids['archive'], $ids['close'],
                ], array_column($first['data']['items'], 'id'));
                assertSame(7, $first['data']['total']);
                assertSame(1, $first['data']['page']);
                assertSame(3, $first['data']['limit']);

                [$secondStatus, $second] = getEventLog($base, 100, ['page' => 2, 'limit' => 3], true);
                assertSame(200, $secondStatus);
                assertSame([
                    $ids['stock'], $ids['update'], $ids['issue'],
                ], array_column($second['data']['items'], 'id'));
                [$outsideStatus, $outside] = getEventLog($base, 100, ['page' => 4, 'limit' => 3], true);
                assertSame(200, $outsideStatus);
                assertSame([], $outside['data']['items']);
                assertSame(7, $outside['data']['total']);

                [$filteredStatus, $filtered] = getEventLog($base, 100, [
                    'operation' => 'issue',
                    'entity_type' => 'booking',
                    'entity_id' => 10,
                    'actor_id' => 100,
                    'date_from' => '2026-12-16',
                    'date_to' => '2026-12-16',
                ], true);
                assertSame(200, $filteredStatus);
                assertSame([$ids['issue']], array_column($filtered['data']['items'], 'id'));
                assertSame('2026-12-16T00:00:00+03:00', $filtered['data']['items'][0]['timestamp']);
                assertSame(100, $filtered['data']['items'][0]['actor_id']);
                assertSame('R2', $filtered['data']['items'][0]['actor_role']);
                assertSame('booking', $filtered['data']['items'][0]['entity_type']);
                assertSame(10, $filtered['data']['items'][0]['entity_id']);
                assertSame('issued', $filtered['data']['items'][0]['new_data']['STATUS']);

                [$createdStatus, $created] = getEventLog($base, 100, ['operation' => 'create'], true);
                assertSame(200, $createdStatus);
                assertSame('[redacted]', $created['data']['items'][0]['new_data']['password']);
                assertSame('[redacted]', $created['data']['items'][0]['new_data']['nested']['api_token']);

                [$limitStatus, $limitError] = getEventLog($base, 100, ['limit' => 101], true);
                assertSame(200, $limitStatus);
                assertSame('INVALID_LIMIT', $limitError['error']);
                [$rangeStatus, $rangeError] = getEventLog($base, 100, [
                    'date_from' => '2026-12-17', 'date_to' => '2026-12-16',
                ], true);
                assertSame(200, $rangeStatus);
                assertSame('INVALID_DATE_RANGE', $rangeError['error']);
                assertSame(1, (int)$pdo->query(
                    "SELECT COUNT(*) FROM b_enplus_access_log WHERE ENDPOINT = 'eventlog.list'"
                )->fetchColumn());
            },
            'real HTTP user.search is fast and owner differs from initiator end to end' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $pdo->exec('DROP TABLE IF EXISTS b_enplus_test_user');
                $pdo->exec("CREATE TABLE b_enplus_test_user (
                    ID INT UNSIGNED NOT NULL PRIMARY KEY,
                    EMAIL VARCHAR(255), NAME VARCHAR(100), SECOND_NAME VARCHAR(100),
                    LAST_NAME VARCHAR(100), LOGIN VARCHAR(255), ACTIVE CHAR(1) DEFAULT 'Y',
                    WORK_COMPANY VARCHAR(255), WORK_POSITION VARCHAR(255)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                addEmployee(100, 'Admin', 'User', 'admin@example.com');
                addEmployee(200, 'Тест', 'Иванов', 'owner@example.com', 'Третьяковская галерея');

                [$deniedStatus] = getUserSearch($base, 200, 'Тест');
                assertSame(403, $deniedStatus);
                $durations = [];
                for ($iteration = 0; $iteration < 20; $iteration++) {
                    $started = hrtime(true);
                    [$status, $response] = getUserSearch($base, 100, 'Тест Иванов', true);
                    $durations[] = (hrtime(true) - $started) / 1_000_000;
                    assertSame(200, $status);
                    assertSame(200, $response['data']['items'][0]['id']);
                }
                $maximum = max($durations);
                assertTrue($maximum < 500.0, sprintf('HTTP user.search took %.3f ms', $maximum));
                echo sprintf("PERF user.search HTTP: iterations=20 avg_ms=%.3f max_ms=%.3f limit_ms=500\n",
                    array_sum($durations) / count($durations), $maximum);

                $date = nextBookingDate();
                insertStock($pdo, $date, 10, 0, 10);
                [$createdStatus, $created] = postBooking($base, 100, [
                    'date_from' => $date,
                    'date_to' => $date,
                    'card_qty' => 2,
                    'owner_id' => 200,
                ], true);
                assertSame(200, $createdStatus);
                assertSame(200, $created['data']['ownerId']);
                assertSame(100, $created['data']['initiatorId']);
                $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' .
                    $created['data']['bookingId'])->fetch();
                assertSame(100, (int)$booking['USER_ID']);
                assertSame(200, (int)$booking['OWNER_ID']);
                $board = (new AdminBoardService())->getBoard();
                $card = $board['new'][0];
                assertSame('Тест Иванов', $card['owner_name']);
                assertSame('Admin User', $card['initiator_name']);
                assertSame('owner@example.com', $card['owner_email']);
                assertSame('admin@example.com', $card['initiator_email']);
            },
            'real HTTP update enforces owner/R2 rights and keeps the same booking identity' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                [$oldDate, $newDate] = updateDatePair();
                insertStock($pdo, $oldDate, 10, 0, 10);
                insertStock($pdo, $newDate, 10, 0, 10);
                [, $created] = postBooking($base, 10, [
                    'date_from' => $oldDate, 'date_to' => $oldDate, 'card_qty' => 2,
                ]);
                $bookingId = (int)$created['data']['bookingId'];

                [$deniedStatus] = putBookingUpdate($base, 200, $bookingId, [
                    'date_from' => $newDate, 'date_to' => $newDate, 'card_qty' => 3,
                ]);
                assertSame(403, $deniedStatus);
                assertSame('booking.update', $pdo->query('SELECT ENDPOINT FROM b_enplus_access_log')->fetchColumn());

                [$status, $response] = putBookingUpdate($base, 10, $bookingId, [
                    'date_from' => $newDate, 'date_to' => $newDate, 'card_qty' => 4,
                ]);
                assertSame(200, $status);
                assertSame($bookingId, $response['data']['bookingId']);
                $booking = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();
                assertSame(10, (int)$booking['USER_ID']);
                assertSame(10, (int)$booking['OWNER_ID']);
                assertSame($newDate, $booking['DATE_FROM']);
                assertSame(4, (int)$booking['CARD_QTY']);
                assertTrue($booking['RETURN_DATE'] > $newDate);
                assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_booking')->fetchColumn());

                [$r2Status] = putBookingUpdate($base, 100, $bookingId, [
                    'date_from' => $oldDate, 'date_to' => $oldDate, 'card_qty' => 3,
                ], true);
                assertSame(200, $r2Status);
            },
            'HTTP update partial shortage rolls back old reservation and all booking fields' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                [$oldDate, $newDate] = updateDatePair();
                insertStock($pdo, $oldDate, 10, 0, 10);
                insertStock($pdo, $newDate, 10, 0, 10);
                [, $created] = postBooking($base, 10, [
                    'date_from' => $oldDate, 'date_to' => $oldDate, 'card_qty' => 2,
                ]);
                $bookingId = (int)$created['data']['bookingId'];
                $pdo->exec('UPDATE b_enplus_card_stock SET RESERVED = 9, AVAILABLE = 1 WHERE STOCK_DATE = ' . $pdo->quote($newDate));
                $before = $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch();

                [$status, $response] = putBookingUpdate($base, 10, $bookingId, [
                    'date_from' => $oldDate, 'date_to' => $newDate, 'card_qty' => 2,
                ]);

                assertSame(200, $status);
                assertSame('VALIDATION_V03', $response['error']);
                assertSame($before, $pdo->query('SELECT * FROM b_enplus_booking WHERE ID = ' . $bookingId)->fetch());
                assertSame(2, (int)$pdo->query('SELECT RESERVED FROM b_enplus_card_stock WHERE STOCK_DATE = ' . $pdo->quote($oldDate))->fetchColumn());
            },
            'real HTTP calcDeadline and reset preserve confirmed and foreign bookings' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                insertClosedDate($pdo, '2026-12-21');
                [$deadlineStatus, $deadline] = postFormEndpoint($base, 10, '/booking/api/v1/booking/calc-deadline', [
                    'date_from' => '2026-12-18', 'date_to' => '2026-12-18',
                ]);
                assertSame(200, $deadlineStatus);
                assertSame('2026-12-22', $deadline['data']['return_date']);

                $date = nextBookingDate();
                insertStock($pdo, $date, 10, 0, 10);
                [, $created] = postBooking($base, 10, ['date_from' => $date, 'date_to' => $date, 'card_qty' => 2]);
                $before = $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll();
                [$resetStatus] = postFormEndpoint($base, 10, '/booking/api/v1/booking/reset', ['form_key' => 'form-A']);
                assertSame(200, $resetStatus);
                assertSame($before, $pdo->query('SELECT * FROM b_enplus_booking ORDER BY ID')->fetchAll());
                assertSame('new', $created['data']['status']);
            },
            'real HTTP myList exposes only current owner new/issued with complete fields' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $issued = addMyBooking(['USER_ID' => 100, 'STATUS' => 'issued', 'IS_OVERDUE' => 'Y']);
                $new = addMyBooking(['DATE_FROM' => '2026-12-18', 'CARD_QTY' => 4]);
                addMyBooking(['STATUS' => 'cancelled']);
                addMyBooking(['STATUS' => 'closed']);
                addMyBooking(['STATUS' => 'archived']);
                addMyBooking(['USER_ID' => 11, 'OWNER_ID' => 11]);

                [$status, $response] = getMyList($base, 10);
                assertSame(200, $status);
                assertSame([$issued, $new], array_column($response['data']['items'], 'id'));
                assertSame(true, $response['data']['items'][0]['is_overdue']);
                assertSame(100, $response['data']['items'][0]['initiator_id']);
                assertSame(10, $response['data']['items'][0]['owner_id']);
                assertSame(false, $response['data']['items'][0]['can_cancel']);
                [, $initiator] = getMyList($base, 100);
                assertSame([], $initiator['data']['items']);
            },
            '100 simultaneous real HTTP POSTs yield floor(25/1) successes and no oversell' => static function () use (
                $pdo,
                $base
            ): void {
                resetMysqlSchema($pdo);
                $date = nextBookingDate();
                insertStock($pdo, $date, 25, 0, 25);

                [$responses, $duration] = postConcurrentBookings($base, $date);
                $successful = 0;
                $validationFailures = 0;
                $raceFailures = 0;
                foreach ($responses as $response) {
                    if ($response['status'] === 200 && ($response['body']['status'] ?? null) === 'success') {
                        $successful++;
                        assertSame('new', $response['body']['data']['status']);
                        continue;
                    }
                    $error = $response['body']['error'] ?? '';
                    if ($response['status'] === 200 && $error === 'INSUFFICIENT_CARDS') {
                        $raceFailures++;
                    } elseif ($response['status'] === 200 && $error === 'VALIDATION_V03') {
                        $validationFailures++;
                    } else {
                        throw new \RuntimeException('Unexpected concurrent response: ' . json_encode($response));
                    }
                }
                assertSame(25, $successful);
                assertSame(75, $validationFailures + $raceFailures);
                assertSame(25, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_booking')->fetchColumn());
                assertSame(25, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_event_log')->fetchColumn());
                $stock = $pdo->query('SELECT * FROM b_enplus_card_stock WHERE STOCK_DATE = ' .
                    $pdo->quote($date))->fetch();
                assertSame(25, (int)$stock['RESERVED']);
                assertSame(0, (int)$stock['AVAILABLE']);
                assertSame(
                    0,
                    (int)$pdo->query(
                        'SELECT COUNT(*) FROM b_enplus_card_stock WHERE AVAILABLE < 0 OR AVAILABLE <> TOTAL - RESERVED'
                    )->fetchColumn()
                );
                echo sprintf(
                    "LOAD HTTP booking: requests=100 success=%d validation_v03=%d race=%d " .
                    "duration_ms=%.3f available=0 negative=0 invariant_errors=0 harness=builtin-php\n",
                    $successful,
                    $validationFailures,
                    $raceFailures,
                    $duration
                );
            },
        ];

        $count = 0;
        foreach ($tests as $name => $test) {
            $test();
            echo "OK Booking HTTP MySQL: {$name}\n";
            $count++;
        }
    } finally {
        stopBookingHttpServer($process, $pipes);
    }

    return $count;
}
