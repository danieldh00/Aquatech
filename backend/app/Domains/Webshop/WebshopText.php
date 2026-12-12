<?php

namespace App\Domains\Webshop;

/**
 * Dutch texts of this domain (lang/nl/webshop.php) as a plain string.
 */
final class WebshopText
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('webshop.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
