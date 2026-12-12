<?php

namespace App\Domains\News;

/**
 * Dutch texts of this domain (lang/nl/news.php) as a plain string.
 */
final class NewsText
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('news.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
