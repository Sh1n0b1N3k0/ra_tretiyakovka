<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Import;

final class IcalParser extends AbstractCalendarParser
{
    public function parse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (trim($content) === '') {
            throw new UnsupportedCalendarFormatException();
        }

        $lines = preg_split('/\r\n|\n|\r/', $content) ?: [];
        $unfolded = [];
        foreach ($lines as $line) {
            if ((str_starts_with($line, ' ') || str_starts_with($line, "\t")) && $unfolded !== []) {
                $last = count($unfolded) - 1;
                $unfolded[$last] .= substr($line, 1);
            } else {
                $unfolded[] = trim($line);
            }
        }

        if (!in_array('BEGIN:VCALENDAR', $unfolded, true)
            || !in_array('END:VCALENDAR', $unfolded, true)
        ) {
            throw new UnsupportedCalendarFormatException();
        }

        $dates = [];
        $inEvent = false;
        $date = null;
        $cancelled = false;
        foreach ($unfolded as $line) {
            if ($line === 'BEGIN:VEVENT') {
                if ($inEvent) {
                    throw new UnsupportedCalendarFormatException();
                }
                $inEvent = true;
                $date = null;
                $cancelled = false;
                continue;
            }
            if ($line === 'END:VEVENT') {
                if (!$inEvent || $date === null) {
                    throw new UnsupportedCalendarFormatException();
                }
                if (!$cancelled) {
                    $dates[] = $date;
                }
                $inEvent = false;
                continue;
            }
            if (!$inEvent || $line === '') {
                continue;
            }
            if ($line === 'STATUS:CANCELLED') {
                $cancelled = true;
            }
            if (str_starts_with($line, 'DTSTART')) {
                $parts = explode(':', $line, 2);
                if (count($parts) !== 2) {
                    throw new UnsupportedCalendarFormatException();
                }
                $date = $this->normalizeIcalDate($parts[1]);
            }
        }

        if ($inEvent) {
            throw new UnsupportedCalendarFormatException();
        }

        return $this->normalizeDates($dates);
    }

    private function normalizeIcalDate(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})(\d{2})(\d{2})(?:T\d{6}Z?)?$/', $value, $matches) !== 1) {
            throw new UnsupportedCalendarFormatException();
        }

        return "{$matches[1]}-{$matches[2]}-{$matches[3]}";
    }
}
