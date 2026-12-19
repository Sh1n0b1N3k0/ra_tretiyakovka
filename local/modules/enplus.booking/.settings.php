<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Access\BookingAccessPolicy;
use Beta\Enplus\Booking\Agent\CronRunner;
use Beta\Enplus\Booking\Import\IcalParser;
use Beta\Enplus\Booking\Import\JsonCalendarParser;
use Beta\Enplus\Booking\Import\XmlCalendarParser;
use Beta\Enplus\Booking\Service\CalendarImportService;
use Beta\Enplus\Booking\Service\EmployeeSearchService;
use Beta\Enplus\Booking\Service\EventLogService;
use Beta\Enplus\Booking\Service\BookingService;
use Beta\Enplus\Booking\Service\AdminBoardService;
use Beta\Enplus\Booking\Service\AvailabilityService;
use Beta\Enplus\Booking\Service\NsiService;
use Beta\Enplus\Booking\Service\UiAccessService;
use Beta\Enplus\Booking\Service\LayoutAssetService;
use Beta\Enplus\Booking\Service\ReservationService;
use Beta\Enplus\Booking\Service\ValidationService;

return [
    'controllers' => [
        'value' => [
            'defaultNamespace' => 'Beta\\Enplus\\Booking\\Controller',
        ],
        'readonly' => true,
    ],
    'services' => [
        'value' => [
            BookingAccessPolicy::class => [
                'className' => BookingAccessPolicy::class,
            ],
            CronRunner::class => [
                'className' => CronRunner::class,
            ],
            BookingService::class => [
                'className' => BookingService::class,
            ],
            AdminBoardService::class => [
                'className' => AdminBoardService::class,
            ],
            CalendarImportService::class => [
                'className' => CalendarImportService::class,
            ],
            EmployeeSearchService::class => [
                'className' => EmployeeSearchService::class,
            ],
            EventLogService::class => [
                'className' => EventLogService::class,
            ],
            AvailabilityService::class => [
                'className' => AvailabilityService::class,
            ],
            NsiService::class => [
                'className' => NsiService::class,
            ],
            UiAccessService::class => [
                'className' => UiAccessService::class,
            ],
            LayoutAssetService::class => [
                'className' => LayoutAssetService::class,
            ],
            ReservationService::class => [
                'className' => ReservationService::class,
            ],
            ValidationService::class => [
                'className' => ValidationService::class,
            ],
            XmlCalendarParser::class => [
                'className' => XmlCalendarParser::class,
            ],
            JsonCalendarParser::class => [
                'className' => JsonCalendarParser::class,
            ],
            IcalParser::class => [
                'className' => IcalParser::class,
            ],
        ],
        'readonly' => true,
    ],
];
