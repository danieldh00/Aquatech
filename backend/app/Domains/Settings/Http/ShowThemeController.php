<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\Theme;
use Illuminate\Http\JsonResponse;

/** Beheer > Kleuren: the colours as they apply now. */
final class ShowThemeController
{
    public function __invoke(Theme $theme): JsonResponse
    {
        return new JsonResponse(ThemeData::from($theme));
    }
}
