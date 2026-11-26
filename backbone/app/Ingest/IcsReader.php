<?php

namespace App\Ingest;

/**
 * A minimal reader for all-day events in an iCalendar (.ics) file.
 */
class IcsReader
{
    /** @return list<array{uid: string, summary: string, start: string, end: string, status?: string, description?: string, url?: string, categories?: string}> */
    public static function events(string $path): array
    {
        // Unfold continuation lines (RFC 5545: a line starting with a space continues the previous one).
        $text = preg_replace("/\r?\n[ \t]/", '', file_get_contents($path));
        $events = [];
        $current = null;

        foreach (preg_split("/\r?\n/", $text) as $line) {
            if ($line === 'BEGIN:VEVENT') {
                $current = [];
            } elseif ($line === 'END:VEVENT' && $current !== null) {
                $events[] = $current;
                $current = null;
            } elseif ($current !== null && str_contains($line, ':')) {
                [$key, $value] = explode(':', $line, 2);
                $name = strtoupper(explode(';', $key)[0]);
                $value = str_replace(['\\,', '\;', '\\n'], [',', ';', "\n"], $value);
                match ($name) {
                    'UID' => $current['uid'] = $value,
                    'SUMMARY' => $current['summary'] = $value,
                    'DTSTART' => $current['start'] = self::date($value),
                    // DTEND for all-day events is exclusive; store the last day.
                    'DTEND' => $current['end'] = date('Y-m-d', strtotime(self::date($value).' -1 day')),
                    'STATUS' => $current['status'] = strtolower($value),
                    'DESCRIPTION' => $current['description'] = $value,
                    'URL' => $current['url'] = $value,
                    'CATEGORIES' => $current['categories'] = $value,
                    default => null,
                };
            }
        }

        return array_map(fn ($e) => $e + ['end' => $e['start']], $events);
    }

    protected static function date(string $value): string
    {
        return substr($value, 0, 4).'-'.substr($value, 4, 2).'-'.substr($value, 6, 2);
    }
}
