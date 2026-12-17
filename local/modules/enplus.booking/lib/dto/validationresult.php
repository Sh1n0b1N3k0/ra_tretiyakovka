<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Dto;

use DateTimeImmutable;

final class ValidationResult
{
    public readonly bool $valid;

    public function __construct(
        public readonly array $errors,
        public readonly array $warnings,
        public readonly DateTimeImmutable $returnDate
    ) {
        $this->valid = $errors === [];
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public function getErrorCodes(): array
    {
        return array_column($this->errors, 'code');
    }

    public function getReturnDate(): DateTimeImmutable
    {
        return $this->returnDate;
    }

    public function toArray(): array
    {
        return [
            'valid' => $this->valid,
            'errors' => $this->errors,
            'warnings' => $this->warnings,
            'return_date' => $this->returnDate->format('Y-m-d'),
        ];
    }
}
