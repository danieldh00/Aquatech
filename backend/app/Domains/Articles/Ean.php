<?php

namespace App\Domains\Articles;

/**
 * EAN/GTIN barcodes: 8, 12, 13 or 14 digits with a valid check digit.
 */
final class Ean
{
    /** The digits without spaces, or null when it is not a valid barcode. */
    public static function clean(string $value): ?string
    {
        $digits = str_replace([' ', '-'], '', trim($value));
        if (preg_match('/^(?:[0-9]{8}|[0-9]{12,14})$/', $digits) !== 1) {
            return null;
        }
        $sum = 0;
        $body = substr($digits, 0, -1);
        $length = strlen($body);
        for ($i = 0; $i < $length; $i++) {
            // From the right: weight 3, 1, 3, 1, ...
            $sum += (int) $body[$length - 1 - $i] * ($i % 2 === 0 ? 3 : 1);
        }
        $check = (10 - $sum % 10) % 10;

        return $check === (int) substr($digits, -1) ? $digits : null;
    }
}
