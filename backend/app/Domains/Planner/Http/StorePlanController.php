<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\PlanStore;
use App\Domains\Planner\PlanView;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Saves a drawing as a new plan of this user (the planner does this by itself, 4 seconds after a change).
 */
final class StorePlanController
{
    public function __invoke(PlanRequest $request, PlanStore $plans): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $plan = $plans->save($user, null, $request->drawing(), '');

        return new JsonResponse(PlanView::saved($plan ?? throw new \LogicException('nieuw plan')), 201);
    }
}
