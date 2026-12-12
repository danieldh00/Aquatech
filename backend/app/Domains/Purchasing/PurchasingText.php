<?php

namespace App\Domains\Purchasing;

/**
 * Dutch texts of this domain (lang/nl/purchasing.php) as a plain string.
 */
final class PurchasingText
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('purchasing.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
