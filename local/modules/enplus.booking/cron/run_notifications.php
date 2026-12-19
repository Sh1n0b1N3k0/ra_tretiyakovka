<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

foreach (['NO_KEEP_STATISTIC', 'NOT_CHECK_PERMISSIONS', 'BX_NO_ACCELERATOR_RESET'] as $constant) {
    if (!defined($constant)) {
        define($constant, true);
    }
}

$documentRoot = null;
$candidates = [
    $_SERVER['DOCUMENT_ROOT'] ?? '',
    dirname(__DIR__, 4),
    dirname(__DIR__, 3),
];
foreach ($candidates as $candidate) {
    $candidate = realpath(rtrim((string)$candidate, '/'));
    if ($candidate !== false && is_file($candidate . '/bitrix/modules/main/include/prolog_before.php')) {
        $documentRoot = $candidate;
        break;
    }
}
if ($documentRoot === null) {
    fwrite(STDERR, "Bitrix document root was not found\n");
    exit(2);
}

$_SERVER['DOCUMENT_ROOT'] = $documentRoot;
if (empty($_SERVER['REQUEST_URI'])) {
    $_SERVER['REQUEST_URI'] = '/';
}
if (empty($_SERVER['REQUEST_METHOD'])) {
    $_SERVER['REQUEST_METHOD'] = 'GET';
}
if (is_dir($documentRoot)) {
    chdir($documentRoot);
}

try {
    require_once $documentRoot . '/bitrix/modules/main/include/prolog_before.php';
    if (!\Bitrix\Main\Loader::includeModule('enplus.booking')) {
        throw new \RuntimeException('Could not include enplus.booking');
    }
    $runner = \Bitrix\Main\DI\ServiceLocator::getInstance()
        ->get(\Beta\Enplus\Booking\Agent\CronRunner::class);
    $result = $runner->run('notifications');
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (\Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n" . $exception->getTraceAsString() . "\n");
    exit(1);
}
