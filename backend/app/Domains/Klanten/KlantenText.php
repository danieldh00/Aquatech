<?php

namespace App\Domains\Klanten;

/**
 * Dutch texts of this domain (lang/nl/klanten.php) as a plain string.
 */
final class KlantenText
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('klanten.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
