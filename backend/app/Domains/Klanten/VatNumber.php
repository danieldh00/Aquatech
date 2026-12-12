<?php

namespace App\Domains\Klanten;

/**
 * A European VAT number: normalising and checking the format per country prefix (the same rules as the old app).
 * Whether the number exists is VIES's answer (VatChecker), not this class's.
 */
final class VatNumber
{
    /** Format of the part after the country prefix, per prefix (Greece uses EL). */
    private const array PATTERNS = [
        'AT' => '/^U\d{8}$/', 'BE' => '/^[01]\d{9}$/', 'BG' => '/^\d{9,10}$/', 'CY' => '/^\d{8}[A-Z]$/', 'CZ' => '/^\d{8,10}$/',
        'DE' => '/^\d{9}$/', 'DK' => '/^\d{8}$/', 'EE' => '/^\d{9}$/', 'EL' => '/^\d{9}$/', 'ES' => '/^[A-Z0-9]\d{7}[A-Z0-9]$/',
        'FI' => '/^\d{8}$/', 'FR' => '/^[A-Z0-9]{2}\d{9}$/', 'HR' => '/^\d{11}$/', 'HU' => '/^\d{8}$/', 'IE' => '/^\d[A-Z0-9+*]\d{5}[A-Z]{1,2}$/',
        'IT' => '/^\d{11}$/', 'LT' => '/^(\d{9}|\d{12})$/', 'LU' => '/^\d{8}$/', 'LV' => '/^\d{11}$/', 'MT' => '/^\d{8}$/',
        'NL' => '/^\d{9}B\d{2}$/', 'PL' => '/^\d{10}$/', 'PT' => '/^\d{9}$/', 'RO' => '/^\d{2,10}$/', 'SE' => '/^\d{12}$/',
        'SI' => '/^\d{8}$/', 'SK' => '/^\d{10}$/',
    ];

    /** Upper case without spaces, dots and dashes; cut at 40 characters so a too long number stays invalid. */
    public static function normalize(?string $raw): string
    {
        return mb_substr((string) preg_replace('/[\s.\-]/u', '', mb_strtoupper((string) $raw)), 0, 40);
    }

    public static function isValid(string $normalized): bool
    {
        $pattern = self::PATTERNS[substr($normalized, 0, 2)] ?? null;

        return $pattern !== null && preg_match($pattern, substr($normalized, 2)) === 1;
    }
}
