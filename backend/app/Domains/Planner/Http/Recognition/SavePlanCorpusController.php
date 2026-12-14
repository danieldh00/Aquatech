<?php

namespace App\Domains\Planner\Http\Recognition;

use App\Domains\Audit\AuditLog;
use App\Domains\Planner\Plan;
use App\Domains\Planner\Recognition\PlanCorpus;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Measuring corpus (ADR 0118): with the setting `planCorpus` on, an approved plan keeps its drawing and the final plan.
 * Codes of the old application: disabled 409, forbidden 403, not_found 404, invalid_image / invalid_plan 400. Only with
 * plannen.goedkeuren, and only for a plan that is approved.
 */
final class SavePlanCorpusController
{
    /** Largest data URL in characters (8 MB of picture as base64, with some room for the prefix). */
    private const int MAX_CHARS = 11_500_000;

    public function __invoke(Request $request, Settings $settings, PlanCorpus $corpus, AuditLog $audit): JsonResponse
    {
        if (! $settings->bool('planCorpus')) {
            return self::error('disabled', 'Het meetcorpus staat uit (Beheer > Koppelingen > AI-sleutel).', 409);
        }
        /** @var User $user */
        $user = $request->user();
        if (! $user->hasRight('plannen.goedkeuren')) {
            return self::error('forbidden', 'Geen toegang.', 403);
        }
        $planId = $request->input('planId');
        $approved = is_string($planId) && Str::isUuid($planId)
            && Plan::query()->whereKey($planId)->whereNull('deleted_at')->where('review_status', Plan::APPROVED)->exists();
        if (! $approved) {
            return self::error('not_found', 'Geen goedgekeurd plan gevonden.', 404);
        }
        $data = $request->input('image');
        $image = is_string($data) && strlen($data) <= self::MAX_CHARS ? PlanCorpus::cleanImage($data) : null;
        if ($image === null) {
            return self::error('invalid_image', 'Ongeldige afbeelding.', 400);
        }
        $finalPlan = PlanCorpus::cleanFinalPlan($request->input('final'), $image['width'], $image['height']);
        if ($finalPlan === null || $finalPlan['areas'] === []) {
            return self::error('invalid_plan', 'Ongeldig plan.', 400);
        }
        $corpus->save((string) $planId, $user->id, $image, $finalPlan);
        $audit->record('plan_corpus.saved', $user->id, ['plan' => $planId]);

        return new JsonResponse(['ok' => true]);
    }

    private static function error(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $code, 'message' => $message], $status);
    }
}
