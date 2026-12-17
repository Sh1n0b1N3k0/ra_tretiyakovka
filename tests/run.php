<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/BookingServiceTest.php';
require_once __DIR__ . '/Unit/AvailabilityServiceTest.php';
require_once __DIR__ . '/Unit/ValidationServiceTest.php';

$count = Enplus\Tests\Unit\runUnitTests();
$count += Enplus\Tests\Unit\runAvailabilityUnitTests();
$count += Enplus\Tests\Unit\runValidationUnitTests();

if (getenv('TEST_MYSQL_DSN')) {
    require_once __DIR__ . '/Integration/BookingServiceMySqlTest.php';
    $count += Enplus\Tests\Integration\runIntegrationTests();
    require_once __DIR__ . '/Integration/AvailabilityServiceMySqlTest.php';
    $count += Enplus\Tests\Integration\runAvailabilityIntegrationTests();
    require_once __DIR__ . '/Integration/ValidationServiceMySqlTest.php';
    $count += Enplus\Tests\Integration\runValidationIntegrationTests();
} else {
    echo "SKIP MySQL: set TEST_MYSQL_DSN, TEST_MYSQL_USER and TEST_MYSQL_PASSWORD to run integration tests\n";
}

echo "Executed {$count} test groups\n";
