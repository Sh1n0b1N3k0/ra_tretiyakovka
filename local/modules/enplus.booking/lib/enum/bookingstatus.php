<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Enum;

enum BookingStatus: string
{
    case New = 'new';
    case Issued = 'issued';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
    case Overdue = 'overdue';
    case Archived = 'archived';

    public function isActive(): bool
    {
        return $this === self::New || $this === self::Issued;
    }
}
