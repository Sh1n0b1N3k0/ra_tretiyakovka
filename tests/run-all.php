<?php
declare(strict_types=1);

/**
 * Единая точка запуска всех автотестов модуля.
 *
 * Запускает в отдельных процессах:
 *  1. tests/run.php — сервисные unit-тесты (+ интеграционные на MySQL, если задан TEST_MYSQL_DSN);
 *  2. standalone PHP-тесты tests/Unit/*Test.php с собственным bootstrap-ом
 *     (их нельзя подключать в run.php: заглушки Битрикса в bootstrap-ах конфликтуют);
 *  3. JS-тесты компонентов: node --test tests/Unit/**\/*.test.js.
 *
 * Использование:
 *   php tests/run-all.php            # node обязателен
 *   php tests/run-all.php --skip-js  # без JS-тестов (если node не установлен)
 *
 * Код выхода: 0 — все наборы прошли, 1 — хотя бы один упал.
 */

$root = dirname(__DIR__);
$skipJs = in_array('--skip-js', $argv, true);
$php = PHP_BINARY;

/**
 * Standalone-файлы: всё из tests/Unit/*Test.php, что не подключено в run.php.
 * Они сами вызывают exit() с кодом результата.
 */
$runPhp = (string)file_get_contents($root . '/tests/run.php');
$standalone = [];
foreach (glob($root . '/tests/Unit/*Test.php') ?: [] as $file) {
    if (!str_contains($runPhp, "'/Unit/" . basename($file) . "'")) {
        $standalone[] = $file;
    }
}
sort($standalone);

$suites = [['tests/run.php', [$php, $root . '/tests/run.php']]];
foreach ($standalone as $file) {
    $suites[] = [substr($file, strlen($root) + 1), [$php, $file]];
}

if (!$skipJs) {
    $jsFiles = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/tests/Unit', FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $item) {
        if (str_ends_with($item->getFilename(), '.test.js')) {
            $jsFiles[] = $item->getPathname();
        }
    }
    sort($jsFiles);
    $suites[] = ['JS: node --test (' . count($jsFiles) . ' files)', array_merge(['node', '--test'], $jsFiles)];
}

$failed = [];
foreach ($suites as [$label, $command]) {
    fwrite(STDOUT, "\n=== {$label}\n");
    // Вывод дочернего процесса пересылается через pipe: при прямой передаче STDOUT
    // и перенаправлении в файл процессы перезаписывали бы вывод друг друга.
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $root);
    if (!is_resource($process)) {
        fwrite(STDERR, "Cannot start: {$label}\n");
        $failed[] = $label;
        continue;
    }
    fclose($pipes[0]);
    stream_copy_to_stream($pipes[1], STDOUT);
    fclose($pipes[1]);
    $code = proc_close($process);
    if ($code !== 0) {
        $failed[] = "{$label} (exit {$code})";
    }
}

fwrite(STDOUT, sprintf("\n=== Итог: наборов %d, упало %d\n", count($suites), count($failed)));
foreach ($failed as $label) {
    fwrite(STDOUT, "FAILED: {$label}\n");
}
if ($skipJs) {
    fwrite(STDOUT, "SKIP JS: запущено с --skip-js\n");
}

exit($failed === [] ? 0 : 1);
