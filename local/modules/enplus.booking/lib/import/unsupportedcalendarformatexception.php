<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Import;

use InvalidArgumentException;

final class UnsupportedCalendarFormatException extends InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct('Неподдерживаемый формат файла. Допустимы: XML, JSON, iCal');
    }
}
