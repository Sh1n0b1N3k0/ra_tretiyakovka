<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Import;

use DOMDocument;
use DOMElement;
use DOMXPath;

final class XmlCalendarParser extends AbstractCalendarParser
{
    public function parse(string $content): array
    {
        if (trim($content) === '') {
            throw new UnsupportedCalendarFormatException();
        }

        $document = new DOMDocument();
        $previousErrors = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadXML($content, LIBXML_NONET | LIBXML_NOBLANKS);
            if (!$loaded) {
                throw new UnsupportedCalendarFormatException();
            }
            $xpath = new DOMXPath($document);
            $items = $xpath->query('//*[local-name()="CalendarItem"]');
            if ($items === false || $items->length === 0) {
                throw new UnsupportedCalendarFormatException();
            }

            $dates = [];
            foreach ($items as $item) {
                if (!$item instanceof DOMElement) {
                    continue;
                }
                $date = $this->elementValue($xpath, $item, 'Date');
                $type = $this->elementValue($xpath, $item, 'DayType');
                if ($date === '' || $type === '') {
                    throw new UnsupportedCalendarFormatException();
                }
                if ($this->isNonWorkingType($type)) {
                    $dates[] = $date;
                }
            }

            return $this->normalizeDates($dates);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }

    private function elementValue(DOMXPath $xpath, DOMElement $item, string $name): string
    {
        $nodes = $xpath->query('./*[local-name()="' . $name . '"]', $item);
        if ($nodes !== false && $nodes->length > 0) {
            return trim((string)$nodes->item(0)?->textContent);
        }

        return trim($item->getAttribute($name));
    }
}
