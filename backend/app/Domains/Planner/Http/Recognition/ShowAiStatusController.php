<?php

namespace App\Domains\Planner\Http\Recognition;

use App\Domains\Planner\Recognition\AiDailyQuota;
use App\Domains\Settings\Settings;
use Illuminate\Http\JsonResponse;

/**
 * Whether reading a plan with the AI is available for this organisation and how many recognitions remain today.
 */
final class ShowAiStatusController
{
    public function __invoke(Settings $settings, AiDailyQuota $quota): JsonResponse
    {
        return new JsonResponse([
            'available' => $settings->bool('aiEnabled') && $settings->string('anthropicApiKey') !== '',
            'remainingToday' => $quota->remaining(),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
