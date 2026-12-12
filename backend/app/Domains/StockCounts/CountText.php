<?php

namespace App\Domains\StockCounts;

/**
 * The texts of the domain StockCounts (lang/nl/stock_counts.php).
 */
final class CountText
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('stock_counts.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
