<?php

namespace App\Domains\Planner\Http\Recognition;

use App\Domains\Planner\Plan;
use App\Domains\Planner\Recognition\PlanRecognitions;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Colour counts from the planner (never the image): after an AI recognition (`recognitionId`, once, only by the user who
 * asked for it) or for an approved plan (`planId`, only with plannen.goedkeuren).
 */
final class LearnPlanController
{
    public function __invoke(Request $request, PlanRecognitions $recognitions): JsonResponse
    {
        $samples = PlanRecognitions::sanitizeSamples($request->input('samples'));
        if ($samples === null) {
            return self::error('invalid_samples', 'Ongeldige gegevens.', 400);
        }
        /** @var User $user */
        $user = $request->user();
        $recognitionId = $request->input('recognitionId');
        if ($recognitionId !== null) {
            if (! is_string($recognitionId) || ! Str::isUuid($recognitionId) || ! $recognitions->addSamples($recognitionId, $samples, $user->id)) {
                return self::error('not_found', 'Herkenning niet gevonden.', 404);
            }

            return new JsonResponse(['ok' => true]);
        }
        $planId = $request->input('planId');
        if ($planId !== null) {
            if (! $user->hasRight('plannen.goedkeuren')) {
                return self::error('forbidden', 'Geen toegang.', 403);
            }
            $approved = is_string($planId) && Str::isUuid($planId)
                && Plan::query()->whereKey($planId)->whereNull('deleted_at')->where('review_status', Plan::APPROVED)->exists();
            if (! $approved) {
                return self::error('not_found', 'Geen goedgekeurd plan gevonden.', 404);
            }
            $recognitions->savePlanSamples($planId, $samples, $user->id);

            return new JsonResponse(['ok' => true]);
        }

        return self::error('invalid_samples', 'Ongeldige gegevens.', 400);
    }

    private static function error(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $code, 'message' => $message], $status);
    }
}
