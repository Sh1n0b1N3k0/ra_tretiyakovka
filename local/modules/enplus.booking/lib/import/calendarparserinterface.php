<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Import;

interface CalendarParserInterface
{
    public function parse(string $content): array;
}
