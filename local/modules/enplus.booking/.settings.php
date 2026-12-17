<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Service\BookingService;
use Beta\Enplus\Booking\Service\ReservationService;

return [
    'services' => [
        'value' => [
            BookingService::class => [
                'className' => BookingService::class,
            ],
            ReservationService::class => [
                'className' => ReservationService::class,
            ],
        ],
        'readonly' => true,
    ],
];
