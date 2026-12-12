<?php

namespace App\Domains\Planner\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Planner\PlanStore;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Approves a plan (`action: approve`) or takes the approval back (`reopen`). Only a quote may hang on an approved plan.
 */
final class ReviewPlanController
{
    public function __invoke(Request $request, string $plan, PlanStore $plans, AuditLog $audit): JsonResponse
    {
        $request->validate(['action' => ['required', Rule::in(['approve', 'reopen'])]]);
        /** @var User $user */
        $user = $request->user();
        $approve = $request->input('action') === 'approve';
        $review = $plans->review($user, $plan, $approve);
        if ($review === null) {
            return PlanResponses::notFound();
        }
        $audit->record($approve ? 'plan_goedgekeurd' : 'plan_heropend', $user->id, ['plan' => $plan]);

        return new JsonResponse(['review' => $review]);
    }
}
