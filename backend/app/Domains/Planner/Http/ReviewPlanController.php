<?php

namespace App\Domains\Planner\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Planner\PlanChangedException;
use App\Domains\Planner\PlanStore;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Approves a plan (`action: approve`, with the `revision` that was looked at) or takes the approval back (`reopen`).
 * Only a quote may hang on an approved plan.
 */
final class ReviewPlanController
{
    public function __invoke(ReviewPlanRequest $request, string $plan, PlanStore $plans, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $approve = $request->input('action') === 'approve';
        try {
            $review = $plans->review($user, $plan, $approve, $request->filled('revision') ? $request->integer('revision') : null);
        } catch (PlanChangedException) {
            return PlanResponses::changedDuringReview();
        }
        if ($review === null) {
            return PlanResponses::notFound();
        }
        $audit->record($approve ? 'plan_goedgekeurd' : 'plan_heropend', $user->id, ['plan' => $plan]);

        return new JsonResponse(['review' => $review]);
    }
}
