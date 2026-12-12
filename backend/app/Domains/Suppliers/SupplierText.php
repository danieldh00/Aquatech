<?php

namespace App\Domains\Suppliers;

/**
 * Dutch texts of this domain (lang/nl/suppliers.php) as a plain string.
 */
final class SupplierText
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('suppliers.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
