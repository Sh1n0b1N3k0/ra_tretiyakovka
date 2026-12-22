<?php
declare(strict_types=1);

use Bitrix\Main\Loader;

// Autoload all module classes
Loader::registerAutoLoadClasses(
    'enplus.booking',
    [
        // Models
        'Beta\Enplus\Booking\Model\BookingTable'          => 'lib/model/booking.php',
        'Beta\Enplus\Booking\Model\CardStockTable'        => 'lib/model/cardstock.php',
        'Beta\Enplus\Booking\Model\ClosedDateTable'       => 'lib/model/closeddate.php',
        'Beta\Enplus\Booking\Model\EventLogTable'         => 'lib/model/eventlog.php',
        'Beta\Enplus\Booking\Model\AccessLogTable'        => 'lib/model/accesslog.php',

        // Enums
        'Beta\Enplus\Booking\Enum\BookingStatus'           => 'lib/enum/bookingstatus.php',

        // Exceptions
        'Beta\Enplus\Booking\Exception\InsufficientCardsException' => 'lib/exception/insufficientcardsexception.php',
        'Beta\Enplus\Booking\Exception\BookingValidationException' => 'lib/exception/bookingvalidationexception.php',

        // Services
        'Beta\Enplus\Booking\Service\BookingService'       => 'lib/service/bookingservice.php',
        'Beta\Enplus\Booking\Service\AdminBoardService'    => 'lib/service/adminboardservice.php',
        'Beta\Enplus\Booking\Service\AvailabilityService'  => 'lib/service/availabilityservice.php',
        'Beta\Enplus\Booking\Service\ReservationService'   => 'lib/service/reservationservice.php',
        'Beta\Enplus\Booking\Service\ValidationService'    => 'lib/service/validationservice.php',
        'Beta\Enplus\Booking\Service\EventLogService'      => 'lib/service/eventlogservice.php',
        'Beta\Enplus\Booking\Service\NsiService'           => 'lib/service/nsiservice.php',
        'Beta\Enplus\Booking\Service\CalendarImportService' => 'lib/service/calendarimportservice.php',
        'Beta\Enplus\Booking\Service\EmployeeSearchService' => 'lib/service/employeesearchservice.php',
        'Beta\Enplus\Booking\Service\UiAccessService'       => 'lib/service/uiaccessservice.php',
        'Beta\Enplus\Booking\Service\LayoutAssetService'    => 'lib/service/layoutassetservice.php',
        'Beta\Enplus\Booking\Service\PublicPageUrl'         => 'lib/service/publicpageurl.php',
        'Beta\Enplus\Booking\Service\OrmDate'               => 'lib/service/ormdate.php',

        // Installation
        'Beta\Enplus\Booking\Install\PublicPagesInstaller' => 'lib/install/publicpagesinstaller.php',

        // Controllers
        'Beta\Enplus\Booking\Controller\BaseController'    => 'lib/controller/base.php',
        'Beta\Enplus\Booking\Controller\Filter\Access'     => 'lib/controller/filter/access.php',
        'Beta\Enplus\Booking\Controller\ErrorMapper'      => 'lib/controller/errormapper.php',
        'Beta\Enplus\Booking\Controller\BookingController' => 'lib/controller/booking.php',
        'Beta\Enplus\Booking\Controller\AdminController'   => 'lib/controller/admin.php',
        'Beta\Enplus\Booking\Controller\NsiController'     => 'lib/controller/nsi.php',
        'Beta\Enplus\Booking\Controller\AvailabilityController' => 'lib/controller/availability.php',
        'Beta\Enplus\Booking\Controller\EventLogController' => 'lib/controller/eventlog.php',
        'Beta\Enplus\Booking\Controller\UserController'    => 'lib/controller/user.php',

        // Access
        'Beta\Enplus\Booking\Access\Model\UserModel'       => 'lib/access/model/usermodel.php',
        'Beta\Enplus\Booking\Access\AccessPolicyInterface' => 'lib/access/accesspolicyinterface.php',
        'Beta\Enplus\Booking\Access\ActionDictionary'      => 'lib/access/actiondictionary.php',
        'Beta\Enplus\Booking\Access\AdminAccessController' => 'lib/access/adminaccesscontroller.php',
        'Beta\Enplus\Booking\Access\Rule\AdminWorkspaceRule' => 'lib/access/rule/adminworkspacerule.php',
        'Beta\Enplus\Booking\Access\Rule\BookingIssueRule' => 'lib/access/rule/bookingissuerule.php',
        'Beta\Enplus\Booking\Access\Rule\BookingCloseRule' => 'lib/access/rule/bookingcloserule.php',
        'Beta\Enplus\Booking\Access\Rule\BookingUncloseRule' => 'lib/access/rule/bookinguncloserule.php',
        'Beta\Enplus\Booking\Access\Rule\BookingUnissueRule' => 'lib/access/rule/bookingunissuerule.php',
        'Beta\Enplus\Booking\Access\Rule\BookingRestoreRule' => 'lib/access/rule/bookingrestorerule.php',
        'Beta\Enplus\Booking\Access\AvailabilityAccessController' => 'lib/access/availabilityaccesscontroller.php',
        'Beta\Enplus\Booking\Access\BookingAccessController' => 'lib/access/bookingaccesscontroller.php',
        'Beta\Enplus\Booking\Access\Rule\BookingCreateRule' => 'lib/access/rule/bookingcreaterule.php',
        'Beta\Enplus\Booking\Access\Rule\BookingCreateForOtherRule' => 'lib/access/rule/bookingcreateforotherrule.php',
        'Beta\Enplus\Booking\Access\Rule\BookingCancelOwnRule' => 'lib/access/rule/bookingcancelownrule.php',
        'Beta\Enplus\Booking\Access\Rule\BookingCancelRule' => 'lib/access/rule/bookingcancelrule.php',
        'Beta\Enplus\Booking\Access\Rule\BookingUpdateOwnRule' => 'lib/access/rule/bookingupdateownrule.php',
        'Beta\Enplus\Booking\Access\Rule\BookingUpdateRule' => 'lib/access/rule/bookingupdaterule.php',
        'Beta\Enplus\Booking\Access\Rule\BookingViewOwnRule' => 'lib/access/rule/bookingviewownrule.php',
        'Beta\Enplus\Booking\Access\Rule\AvailabilityViewRule' => 'lib/access/rule/availabilityviewrule.php',
        'Beta\Enplus\Booking\Access\NsiAccessController'   => 'lib/access/nsiaccesscontroller.php',
        'Beta\Enplus\Booking\Access\Rule\NsiEditRule'      => 'lib/access/rule/nsieditrule.php',
        'Beta\Enplus\Booking\Access\Rule\NsiViewRule'      => 'lib/access/rule/nsiviewrule.php',
        'Beta\Enplus\Booking\Access\BookingAccessPolicy'   => 'lib/access/bookingaccesspolicy.php',
        'Beta\Enplus\Booking\Access\Rule\BookingAccessRule' => 'lib/access/rule/bookingaccessrule.php',
        'Beta\Enplus\Booking\Access\Rule\CanBookRule'      => 'lib/access/rule/canbookrule.php',
        'Beta\Enplus\Booking\Access\Rule\CanCloseRule'     => 'lib/access/rule/cancloserule.php',
        'Beta\Enplus\Booking\Access\Rule\CanCreateForOtherRule' => 'lib/access/rule/cancreateforotherrule.php',
        'Beta\Enplus\Booking\Access\Rule\CanIssueRule'     => 'lib/access/rule/canissuerule.php',
        'Beta\Enplus\Booking\Access\Rule\CanViewNsiRule'   => 'lib/access/rule/canviewnsirule.php',
        'Beta\Enplus\Booking\Access\Rule\CanViewLogRule'   => 'lib/access/rule/canviewlogrule.php',
        'Beta\Enplus\Booking\Access\Rule\EventlogViewRule' => 'lib/access/rule/eventlogviewrule.php',

        // Agents
        'Beta\Enplus\Booking\Agent\NotificationAgent'      => 'lib/agent/notificationagent.php',
        'Beta\Enplus\Booking\Agent\ArchiveAgent'           => 'lib/agent/archiveagent.php',
        'Beta\Enplus\Booking\Agent\OverdueAgent'           => 'lib/agent/overdueagent.php',
        'Beta\Enplus\Booking\Agent\BookingAgent'           => 'lib/agent/bookingagent.php',
        'Beta\Enplus\Booking\Agent\CronRunner'             => 'lib/agent/cronrunner.php',

        // DTO
        'Beta\Enplus\Booking\Dto\BookingDto'               => 'lib/dto/bookingdto.php',
        'Beta\Enplus\Booking\Dto\ValidationResult'         => 'lib/dto/validationresult.php',

        // Import (Phase 2)
        'Beta\Enplus\Booking\Import\CalendarParserInterface' => 'lib/import/calendarparserinterface.php',
        'Beta\Enplus\Booking\Import\AbstractCalendarParser' => 'lib/import/abstractcalendarparser.php',
        'Beta\Enplus\Booking\Import\UnsupportedCalendarFormatException' => 'lib/import/unsupportedcalendarformatexception.php',
        'Beta\Enplus\Booking\Import\XmlCalendarParser'     => 'lib/import/xmlcalendarparser.php',
        'Beta\Enplus\Booking\Import\JsonCalendarParser'    => 'lib/import/jsoncalendarparser.php',
        'Beta\Enplus\Booking\Import\IcalParser'            => 'lib/import/icalparser.php',

        // Mail installation
        'Beta\Enplus\Booking\Mail\MailSettings'            => 'lib/mail/mailsettings.php',
        'Beta\Enplus\Booking\Mail\MailTemplateInstaller'   => 'lib/mail/mailtemplateinstaller.php',
    ]
);

\Beta\Enplus\Booking\Access\BookingAccessPolicy::register();
