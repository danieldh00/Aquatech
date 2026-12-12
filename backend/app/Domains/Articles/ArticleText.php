<?php

namespace App\Domains\Articles;

/**
 * Dutch texts of this domain (lang/nl/articles.php) as a plain string.
 */
final class ArticleText
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('articles.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
