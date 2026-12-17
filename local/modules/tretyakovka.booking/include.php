<?php
declare(strict_types=1);

use Bitrix\Main\Loader;

// Autoload all module classes
Loader::registerAutoLoadClasses(
    'tretyakovka.booking',
    [
        // Models
        'Tretyakovka\Booking\Model\BookingTable'          => 'lib/model/booking.php',
        'Tretyakovka\Booking\Model\CardStockTable'        => 'lib/model/cardstock.php',
        'Tretyakovka\Booking\Model\ClosedDateTable'       => 'lib/model/closeddate.php',
        'Tretyakovka\Booking\Model\BookingLimitTable'     => 'lib/model/bookinglimit.php',
        'Tretyakovka\Booking\Model\EventLogTable'         => 'lib/model/eventlog.php',
        'Tretyakovka\Booking\Model\AccessLogTable'        => 'lib/model/accesslog.php',

        // Services
        'Tretyakovka\Booking\Service\BookingService'       => 'lib/service/bookingservice.php',
        'Tretyakovka\Booking\Service\AvailabilityService'  => 'lib/service/availabilityservice.php',
        'Tretyakovka\Booking\Service\ReservationService'   => 'lib/service/reservationservice.php',
        'Tretyakovka\Booking\Service\ValidationService'    => 'lib/service/validationservice.php',
        'Tretyakovka\Booking\Service\NotificationService'  => 'lib/service/notificationservice.php',
        'Tretyakovka\Booking\Service\EventLogService'      => 'lib/service/eventlogservice.php',

        // Controllers
        'Tretyakovka\Booking\Controller\BaseController'    => 'lib/controller/base.php',
        'Tretyakovka\Booking\Controller\BookingController' => 'lib/controller/booking.php',
        'Tretyakovka\Booking\Controller\AdminController'   => 'lib/controller/admin.php',
        'Tretyakovka\Booking\Controller\NsiController'     => 'lib/controller/nsi.php',
        'Tretyakovka\Booking\Controller\AvailabilityController' => 'lib/controller/availability.php',
        'Tretyakovka\Booking\Controller\AuthController'    => 'lib/controller/auth.php',
        'Tretyakovka\Booking\Controller\EventLogController' => 'lib/controller/eventlog.php',

        // Access
        'Tretyakovka\Booking\Access\BookingAccessPolicy'   => 'lib/access/bookingaccesspolicy.php',
        'Tretyakovka\Booking\Access\Rule\CanBookRule'      => 'lib/access/rule/canbookrule.php',
        'Tretyakovka\Booking\Access\Rule\CanIssueRule'     => 'lib/access/rule/canissuerule.php',
        'Tretyakovka\Booking\Access\Rule\CanViewNsiRule'   => 'lib/access/rule/canviewnsirule.php',
        'Tretyakovka\Booking\Access\Rule\CanViewLogRule'   => 'lib/access/rule/canviewlogrule.php',

        // Agents
        'Tretyakovka\Booking\Agent\NotificationAgent'      => 'lib/agent/notificationagent.php',
        'Tretyakovka\Booking\Agent\OverdueAgent'           => 'lib/agent/overdueagent.php',
        'Tretyakovka\Booking\Agent\BookingAgent'           => 'lib/agent/bookingagent.php',

        // DTO
        'Tretyakovka\Booking\Dto\BookingDto'               => 'lib/dto/bookingdto.php',

        // Import (Phase 2)
        'Tretyakovka\Booking\Import\XmlCalendarParser'     => 'lib/import/xmlcalendarparser.php',
        'Tretyakovka\Booking\Import\JsonCalendarParser'    => 'lib/import/jsoncalendarparser.php',
        'Tretyakovka\Booking\Import\IcalParser'            => 'lib/import/icalparser.php',
    ]
);
