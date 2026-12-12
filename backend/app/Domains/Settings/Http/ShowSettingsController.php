<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\Settings;
use Illuminate\Http\JsonResponse;

/**
 * Beheer > Instellingen: every general setting with its value and limits. Secrets only as `set` and a hint.
 */
final class ShowSettingsController
{
    public function __invoke(Settings $settings): JsonResponse
    {
        return new JsonResponse(['data' => $settings->view()]);
    }
}
