<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\Theme;

/**
 * Beheer > Kleuren as the API returns it: the colours as they apply, the defaults and the minimal contrast per colour.
 */
final class ThemeData
{
    /**
     * @return array{data: array<string, string>, defaults: array<string, string>, minimum_contrast: array<string, float>}
     */
    public static function from(Theme $theme): array
    {
        return [
            'data' => $theme->colors(),
            'defaults' => Theme::defaults(),
            'minimum_contrast' => array_map(static fn (array $field): float => $field[2], Theme::FIELDS),
        ];
    }
}
