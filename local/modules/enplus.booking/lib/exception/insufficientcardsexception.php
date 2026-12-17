<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Exception;

final class InsufficientCardsException extends \DomainException
{
    public function __construct(
        public readonly string $stockDate,
        public readonly int $available,
        public readonly int $requested
    ) {
        parent::__construct(
            "INSUFFICIENT_CARDS: {$stockDate}; available={$available}; requested={$requested}"
        );
    }
}
