<?php

namespace App\Domains\Stock;

/**
 * The texts of the domain Stock (lang/nl/stock.php).
 */
final class StockText
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('stock.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
