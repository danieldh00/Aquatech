<?php

namespace App\Domains\Team;

/**
 * Dutch texts of this domain (lang/nl/team.php) as a plain string.
 */
final class TeamText
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('team.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
