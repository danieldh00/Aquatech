<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\PlanStore;
use App\Domains\Planner\PlanView;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Saves a drawing over an existing plan this user may see. A changed approved plan goes back for review, unless the
 * user may approve plans.
 */
final class UpdatePlanController
{
    public function __invoke(PlanRequest $request, string $plan, PlanStore $plans): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $saved = $plans->save($user, $plan, $request->drawing(), '');

        return $saved === null ? PlanResponses::notFound() : new JsonResponse(PlanView::saved($saved));
    }
}
