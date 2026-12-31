<?php

namespace Tests\Unit\Pariteit;

/**
 * On purpose different from the old shop since TAK-0633: every lead time counts working days and reads "Leverbaar in 1-2
 * werkdagen". This turns the lead times in a golden file into the new words, so everything else stays compared.
 */
final class LeadTimes
{
    /** The JSON of a golden file with the lead times as the shop shows them now. */
    public static function inWorkingDays(string $json): string
    {
        return (string) preg_replace([
            '/("lead": ?\{"min": ?\d+, ?"max": ?\d+), ?"day_type": ?"\w+"/',
            '/("day_type": ?)"calendar"/',
            '/In nalevering, levertijd ca\. (\S+) (?:werk)?dag/',
            '/(?<=")Levertijd ca\. (\S+) (?:werk)?dag/',
            '/(?<=")levertijd ca\. (\S+) (?:werk)?dag/',
            '/("lead_text": ?"\S+ )dag/',
            '/Verwachte levertijd: ca\. /',
            '/("eta": ?)"ca\."/i',
            '/("eta": ?)"ca\. /i',
            '/("eta": ?)"direct"/i',
            '/("eta": ?)"op aanvraag"/i',
        ], [
            '$1',
            '$1"working"',
            'Leverbaar in $1 werkdag',
            'Leverbaar in $1 werkdag',
            'leverbaar in $1 werkdag',
            '$1werkdag',
            'Leverbaar in ',
            '$1"Levertijd op aanvraag"',
            '$1"Leverbaar in ',
            '$1"Direct"',
            '$1"Levertijd op aanvraag"',
        ], $json);
    }
}
