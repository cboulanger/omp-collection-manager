<?php

/**
 * @file classes/volume/IcsCalendar.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class IcsCalendar
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The dated milestones of a volume as an iCalendar file (RFC 5545),
 *        one all-day event each.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

class IcsCalendar
{
    /** @param Milestone[] $milestones */
    public static function render(string $calendarName, array $milestones, string $uidDomain, string $stamp): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//OMP Collection Manager//Volume timeline//EN',
            'CALSCALE:GREGORIAN',
            'X-WR-CALNAME:' . self::escape($calendarName),
        ];
        foreach ($milestones as $milestone) {
            if ($milestone->date === null) {
                continue;
            }
            $start = str_replace('-', '', $milestone->date);
            $end = (new \DateTimeImmutable($milestone->date))->modify('+1 day')->format('Ymd');
            array_push(
                $lines,
                'BEGIN:VEVENT',
                'UID:ocm-' . ($milestone->id ?? ($milestone->isOwnDeadline ? 'own-deadline' : $milestone->seq)) . '@' . $uidDomain,
                'DTSTAMP:' . $stamp,
                'DTSTART;VALUE=DATE:' . $start,
                'DTEND;VALUE=DATE:' . $end,
                'SUMMARY:' . self::escape($milestone->label),
                'END:VEVENT'
            );
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    /** RFC 5545 3.1: lines longer than 75 octets continue on lines starting with a space. */
    private static function fold(string $line): string
    {
        $parts = [];
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > 75) {
                $parts[] = $current;
                $current = ' ';
            }
            $current .= $char;
        }
        $parts[] = $current;

        return implode("\r\n", $parts);
    }

    private static function escape(string $text): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\\;', '\\,', '\\n', '\\n'], $text);
    }
}
