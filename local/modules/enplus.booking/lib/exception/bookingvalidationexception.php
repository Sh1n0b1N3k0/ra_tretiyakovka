<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Exception;

use Beta\Enplus\Booking\Dto\ValidationResult;

final class BookingValidationException extends \DomainException
{
    public function __construct(private readonly ValidationResult $validationResult)
    {
        parent::__construct($validationResult->errors[0]['code'] ?? 'VALIDATION_FAILED');
    }

    public function getValidationResult(): ValidationResult
    {
        return $this->validationResult;
    }
}
