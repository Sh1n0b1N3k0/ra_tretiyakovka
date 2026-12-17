<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Access\BookingAccessPolicy;
use Beta\Enplus\Booking\Service\BookingService;
use Beta\Enplus\Booking\Service\AvailabilityService;
use Beta\Enplus\Booking\Service\NsiService;
use Beta\Enplus\Booking\Service\ReservationService;
use Beta\Enplus\Booking\Service\ValidationService;

return [
    'services' => [
        'value' => [
            BookingAccessPolicy::class => [
                'className' => BookingAccessPolicy::class,
            ],
            BookingService::class => [
                'className' => BookingService::class,
            ],
            AvailabilityService::class => [
                'className' => AvailabilityService::class,
            ],
            NsiService::class => [
                'className' => NsiService::class,
            ],
            ReservationService::class => [
                'className' => ReservationService::class,
            ],
            ValidationService::class => [
                'className' => ValidationService::class,
            ],
        ],
        'readonly' => true,
    ],
];
