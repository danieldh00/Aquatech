<?php

namespace App\Domains\PriceAgreements;

/**
 * Dutch texts of this domain (lang/nl/prijsafspraken.php) as a plain string.
 */
final class PriceAgreementText
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('prijsafspraken.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
