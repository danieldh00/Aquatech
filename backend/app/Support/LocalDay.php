<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The Dutch calendar day of a stored moment. Times are kept in UTC, so cutting the first ten characters of such a
 * time shows the previous day for everything between midnight and 01:00 (02:00 in summer) (Melding: TAK-0395).
 */
final class LocalDay
{
    /** The day as yyyy-mm-dd; an empty text without a moment. */
    public static function of(?string $moment): string
    {
        return $moment === null || $moment === '' ? '' : CarbonImmutable::parse($moment, 'UTC')->setTimezone('Europe/Amsterdam')->toDateString();
    }

    /** The day as the screens show it ("12 dec 2026"); an empty text without a moment. */
    public static function label(?string $moment): string
    {
        $day = self::of($moment);

        // Carbon writes a dot after a short Dutch month; the screens (Intl in the browser) do not.
        return $day === '' ? '' : str_replace('.', '', CarbonImmutable::parse($day)->settings(['locale' => 'nl'])->isoFormat('D MMM YYYY'));
    }
}
