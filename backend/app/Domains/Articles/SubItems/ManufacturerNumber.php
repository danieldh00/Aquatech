<?php

namespace App\Domains\Articles\SubItems;

/**
 * The "Fabrikantnummer" of an article (Melding: TAK-0643). Excel and people write one number in several ways, so numbers
 * are compared without spaces, leading zeros and capitals.
 */
final class ManufacturerNumber
{
    public const int MAX = 60;

    /** The number as it is stored: as typed, with ordinary single spaces. */
    public static function clean(string $number): string
    {
        return trim((string) preg_replace('/[\s\p{Z}\p{Cf}]+/u', ' ', $number));
    }

    /** What two writings of the same number have in common; empty when there is no number in it. */
    public static function key(string $number): string
    {
        return ltrim(mb_strtoupper(str_replace(' ', '', self::clean($number))), '0');
    }

    /**
     * The same comparison in PostgreSQL; the unique index of migration 0700 uses this expression.
     *
     * @param  literal-string  $column
     * @return literal-string
     */
    public static function sqlKey(string $column): string
    {
        return 'ltrim(upper(regexp_replace('.$column.", '\\s', '', 'g')), '0')";
    }
}
