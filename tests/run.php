<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/BookingServiceTest.php';

$count = Enplus\Tests\Unit\runUnitTests();

if (getenv('TEST_MYSQL_DSN')) {
    require_once __DIR__ . '/Integration/BookingServiceMySqlTest.php';
    $count += Enplus\Tests\Integration\runIntegrationTests();
} else {
    echo "SKIP MySQL: set TEST_MYSQL_DSN, TEST_MYSQL_USER and TEST_MYSQL_PASSWORD to run integration tests\n";
}

echo "Executed {$count} test groups\n";
