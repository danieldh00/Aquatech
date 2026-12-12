<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\PlanStore;
use App\Domains\Planner\PlanView;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One plan with its drawing (background included), for the planner.
 */
final class ShowPlanController
{
    public function __invoke(Request $request, string $plan, PlanStore $plans): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $found = $plans->find($user, $plan);

        return $found === null ? PlanResponses::notFound() : new JsonResponse(PlanView::detail($found), 200, ['Cache-Control' => 'no-store']);
    }
}
