<?php

namespace App\Domains\Settings;

/**
 * Dutch texts of this domain (lang/nl/settings.php) as a plain string.
 */
final class SettingsText
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('settings.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
