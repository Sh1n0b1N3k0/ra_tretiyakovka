<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Import;

final class JsonCalendarParser extends AbstractCalendarParser
{
    public function parse(string $content): array
    {
        if (trim($content) === '') {
            throw new UnsupportedCalendarFormatException();
        }

        try {
            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UnsupportedCalendarFormatException();
        }

        if (is_array($data) && !array_is_list($data)) {
            $items = null;
            foreach (['non_working_days', 'dates', 'days', 'items', 'calendar'] as $key) {
                if (isset($data[$key]) && is_array($data[$key])) {
                    $items = $data[$key];
                    break;
                }
            }
            if ($items === null) {
                throw new UnsupportedCalendarFormatException();
            }
        } elseif (is_array($data)) {
            $items = $data;
        } else {
            throw new UnsupportedCalendarFormatException();
        }

        $dates = [];
        foreach ($items as $item) {
            if (is_string($item)) {
                $dates[] = $item;
                continue;
            }
            if (!is_array($item)) {
                throw new UnsupportedCalendarFormatException();
            }

            $date = $this->value($item, ['date', 'Date', 'CLOSED_DATE']);
            if (!is_string($date)) {
                throw new UnsupportedCalendarFormatException();
            }
            $type = $this->value($item, ['DayType', 'day_type', 'type', 'status']);
            $flag = $this->value($item, [
                'is_non_working',
                'non_working',
                'isDayOff',
                'is_day_off',
                'holiday',
            ]);
            if ($type !== null && !$this->isNonWorkingType($type)) {
                continue;
            }
            if ($type === null && $flag !== null && !$this->isNonWorkingType($flag)) {
                continue;
            }
            $dates[] = $date;
        }

        return $this->normalizeDates($dates);
    }

    private function value(array $item, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $item)) {
                return $item[$key];
            }
        }

        return null;
    }
}
