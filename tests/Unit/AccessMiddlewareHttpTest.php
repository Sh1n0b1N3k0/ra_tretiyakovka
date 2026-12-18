<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/AccessMiddlewareTest.php';

use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\Unit\accessMiddlewareMatrix;

function startAccessMiddlewareHttpServer(): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    assertTrue($socket !== false, "Could not allocate HTTP port: {$errorMessage}");
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int)substr($name, strrpos($name, ':') + 1);
    $root = dirname(__DIR__, 2);
    $process = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:{$port}", $root . '/tests/Http/access-router.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $root,
        array_merge(getenv(), ['PHP_CLI_SERVER_WORKERS' => '8'])
    );
    assertTrue(is_resource($process), 'Could not start access HTTP server');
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
        throw new RuntimeException('Access HTTP server did not become ready');
    }

    return [$process, $pipes, $base];
}

function stopAccessMiddlewareHttpServer(mixed $process, array $pipes): string
{
    proc_terminate($process);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    return $output;
}

function accessMiddlewareRequest(string $base, array $case, int $userId): array
{
    $url = $base . '/access?' . http_build_query(['endpoint' => $case['endpoint'], 'user' => $userId]);
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'X-Test-IP: 203.0.113.141',
            'User-Agent: AccessMiddlewareHttpTest/1.0',
        ],
    ]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    assertTrue(is_string($body), "HTTP access request failed: {$error}");

    return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
}

function assertAccessHttpSuccess(array $case, int $status, array $response): void
{
    assertSame(200, $status, $case['endpoint']);
    assertSame('success', $response['status'], $case['endpoint']);
    assertSame(true, $response['data']['action_reached'], $case['endpoint']);
    assertSame([], $response['access_log'], $case['endpoint']);
}

function assertAccessHttpDenied(array $case, int $userId, int $status, array $response): void
{
    assertSame(403, $status, $case['endpoint']);
    assertSame('ACCESS_DENIED', $response['error'], $case['endpoint']);
    assertSame(false, $response['data']['action_reached'], $case['endpoint']);
    assertSame(1, count($response['access_log']), $case['endpoint']);
    $log = $response['access_log'][0];
    assertSame($userId, (int)$log['USER_ID'], $case['endpoint']);
    assertSame($case['endpoint'], $log['ENDPOINT']);
    assertSame('203.0.113.141', $log['IP'], $case['endpoint']);
    assertSame('AccessMiddlewareHttpTest/1.0', $log['USER_AGENT'], $case['endpoint']);
    $loggedAt = new DateTimeImmutable($log['LOG_TIME'], new DateTimeZone('Europe/Moscow'));
    assertTrue(abs(time() - $loggedAt->getTimestamp()) < 5, 'HTTP AccessLog timestamp is not current MSK');
}

[$process, $pipes, $base] = startAccessMiddlewareHttpServer();
$failures = 0;
try {
    $tests = [
        'HTTP R2 reaches all 21 actions without AccessLog writes' => static function () use ($base): void {
            foreach (accessMiddlewareMatrix() as $case) {
                [$status, $response] = accessMiddlewareRequest($base, $case, 100);
                assertAccessHttpSuccess($case, $status, $response);
            }
        },
        'HTTP R1 preserves self endpoints and every R2 denial is logged once before dispatch' => static function () use ($base): void {
            foreach (accessMiddlewareMatrix() as $case) {
                [$status, $response] = accessMiddlewareRequest($base, $case, 200);
                if ($case['r1_allowed']) {
                    assertAccessHttpSuccess($case, $status, $response);
                } else {
                    assertAccessHttpDenied($case, 200, $status, $response);
                }
            }
        },
        'HTTP anonymous receives 403 and one complete AccessLog row for every action' => static function () use ($base): void {
            foreach (accessMiddlewareMatrix() as $case) {
                [$status, $response] = accessMiddlewareRequest($base, $case, 0);
                assertAccessHttpDenied($case, 0, $status, $response);
            }
        },
    ];

    foreach ($tests as $name => $test) {
        try {
            $test();
            fwrite(STDOUT, "PASS: {$name}\n");
        } catch (Throwable $exception) {
            $failures++;
            fwrite(STDERR, "FAIL: {$name}\n{$exception->getMessage()}\n{$exception->getTraceAsString()}\n");
        }
    }
} finally {
    $serverOutput = stopAccessMiddlewareHttpServer($process, $pipes);
    if ($failures > 0 && trim($serverOutput) !== '') {
        fwrite(STDERR, $serverOutput . "\n");
    }
}

fwrite(STDOUT, sprintf(
    "AccessMiddleware HTTP tests with Engine test doubles: %d passed, %d failed.\n",
    count($tests) - $failures,
    $failures
));
exit($failures === 0 ? 0 : 1);
