<?php

namespace App\Domains\Settings\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\Theme;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** Saves the colour theme; the app picks it up at the next page load through /api/theme.css. */
final class UpdateThemeController
{
    public function __invoke(ThemeRequest $request, Theme $theme, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $theme->save($request->colors());
        $colors = $theme->colors();
        $audit->record('theme.updated', $actor->id, $colors);

        return new JsonResponse(ThemeData::from($theme));
    }
}
