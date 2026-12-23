<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\PlanChangedException;
use App\Domains\Planner\PlanStore;
use App\Domains\Planner\PlanView;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Saves a drawing over an existing plan this user may see. A changed approved plan goes back for review, unless the
 * user may approve plans. With a `revision` that is no longer the current one nothing is saved: 409 `plan_changed`.
 */
final class UpdatePlanController
{
    public function __invoke(PlanRequest $request, string $plan, PlanStore $plans): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        try {
            $saved = $plans->save($user, $plan, $request->drawing(), '', $request->revision());
        } catch (PlanChangedException) {
            return PlanResponses::changed();
        }

        return $saved === null ? PlanResponses::notFound() : new JsonResponse(PlanView::saved($saved));
    }
}
