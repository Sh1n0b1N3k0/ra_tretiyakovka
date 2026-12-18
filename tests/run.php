<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/BookingServiceTest.php';
require_once __DIR__ . '/Unit/AvailabilityServiceTest.php';
require_once __DIR__ . '/Unit/ValidationServiceTest.php';
require_once __DIR__ . '/Unit/ReservationServiceTest.php';
require_once __DIR__ . '/Unit/CalendarImportTest.php';
require_once __DIR__ . '/Unit/BookingCreateTest.php';
require_once __DIR__ . '/Unit/BookingUpdateTest.php';
require_once __DIR__ . '/Unit/BookingCancelTest.php';
require_once __DIR__ . '/Unit/BookingIssueTest.php';
require_once __DIR__ . '/Unit/BookingCloseTest.php';
require_once __DIR__ . '/Unit/BookingUnissueTest.php';
require_once __DIR__ . '/Unit/BookingUncloseTest.php';
require_once __DIR__ . '/Unit/BookingRestoreTest.php';
require_once __DIR__ . '/Unit/EventLogTest.php';
require_once __DIR__ . '/Unit/EventLogListTest.php';
require_once __DIR__ . '/Unit/NotificationAgentTest.php';
require_once __DIR__ . '/Unit/AdminBoardTest.php';
require_once __DIR__ . '/Unit/OverdueAgentTest.php';
require_once __DIR__ . '/Unit/ArchiveAgentTest.php';
require_once __DIR__ . '/Unit/EmployeeSearchTest.php';

$count = Enplus\Tests\Unit\runUnitTests();
$count += Enplus\Tests\Unit\runAvailabilityUnitTests();
$count += Enplus\Tests\Unit\runValidationUnitTests();
$count += Enplus\Tests\Unit\runReservationUnitTests();
$count += Enplus\Tests\Unit\runCalendarImportUnitTests();
$count += Enplus\Tests\Unit\runBookingCreateUnitTests();
$count += Enplus\Tests\Unit\runBookingUpdateUnitTests();
$count += Enplus\Tests\Unit\runBookingCancelUnitTests();
$count += Enplus\Tests\Unit\runBookingIssueUnitTests();
$count += Enplus\Tests\Unit\runBookingCloseUnitTests();
$count += Enplus\Tests\Unit\runBookingUnissueUnitTests();
$count += Enplus\Tests\Unit\runBookingUncloseUnitTests();
$count += Enplus\Tests\Unit\runBookingRestoreUnitTests();
$count += Enplus\Tests\Unit\runEventLogUnitTests();
$count += Enplus\Tests\Unit\runEventLogListUnitTests();
$count += Enplus\Tests\Unit\runNotificationAgentUnitTests();
$count += Enplus\Tests\Unit\runAdminBoardUnitTests();
$count += Enplus\Tests\Unit\runOverdueAgentUnitTests();
$count += Enplus\Tests\Unit\runArchiveAgentUnitTests();
$count += Enplus\Tests\Unit\runEmployeeSearchUnitTests();

if (getenv('TEST_MYSQL_DSN')) {
    require_once __DIR__ . '/Integration/BookingServiceMySqlTest.php';
    $count += Enplus\Tests\Integration\runIntegrationTests();
    require_once __DIR__ . '/Integration/BookingUpdateMySqlTest.php';
    $count += Enplus\Tests\Integration\runBookingUpdateIntegrationTests();
    require_once __DIR__ . '/Integration/BookingCancelMySqlTest.php';
    $count += Enplus\Tests\Integration\runBookingCancelIntegrationTests();
    require_once __DIR__ . '/Integration/BookingUnissueMySqlTest.php';
    $count += Enplus\Tests\Integration\runBookingUnissueIntegrationTests();
    require_once __DIR__ . '/Integration/BookingUncloseMySqlTest.php';
    $count += Enplus\Tests\Integration\runBookingUncloseIntegrationTests();
    require_once __DIR__ . '/Integration/BookingRestoreMySqlTest.php';
    $count += Enplus\Tests\Integration\runBookingRestoreIntegrationTests();
    require_once __DIR__ . '/Integration/EventLogMySqlTest.php';
    $count += Enplus\Tests\Integration\runEventLogIntegrationTests();
    require_once __DIR__ . '/Integration/EventLogListMySqlTest.php';
    $count += Enplus\Tests\Integration\runEventLogListIntegrationTests();
    require_once __DIR__ . '/Integration/AvailabilityServiceMySqlTest.php';
    $count += Enplus\Tests\Integration\runAvailabilityIntegrationTests();
    require_once __DIR__ . '/Integration/ValidationServiceMySqlTest.php';
    $count += Enplus\Tests\Integration\runValidationIntegrationTests();
    require_once __DIR__ . '/Integration/ReservationServiceMySqlTest.php';
    $count += Enplus\Tests\Integration\runReservationIntegrationTests();
    require_once __DIR__ . '/Integration/CalendarImportMySqlTest.php';
    $count += Enplus\Tests\Integration\runCalendarImportIntegrationTests();
    require_once __DIR__ . '/Integration/BookingHttpMySqlTest.php';
    $count += Enplus\Tests\Integration\runBookingHttpIntegrationTests();
    require_once __DIR__ . '/Integration/NotificationAgentMySqlTest.php';
    $count += Enplus\Tests\Integration\runNotificationAgentIntegrationTests();
    require_once __DIR__ . '/Integration/AdminBoardMySqlTest.php';
    $count += Enplus\Tests\Integration\runAdminBoardIntegrationTests();
    require_once __DIR__ . '/Integration/EmployeeSearchMySqlTest.php';
    $count += Enplus\Tests\Integration\runEmployeeSearchIntegrationTests();
    require_once __DIR__ . '/Integration/OverdueAgentMySqlTest.php';
    $count += Enplus\Tests\Integration\runOverdueAgentIntegrationTests();
    require_once __DIR__ . '/Integration/ArchiveAgentMySqlTest.php';
    $count += Enplus\Tests\Integration\runArchiveAgentIntegrationTests();
} else {
    echo "SKIP MySQL: set TEST_MYSQL_DSN, TEST_MYSQL_USER and TEST_MYSQL_PASSWORD to run integration tests\n";
}

echo "Executed {$count} test groups\n";
