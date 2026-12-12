<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\PlanStore;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Removes a plan from "Mijn plannen". It stays in the timeline and a beheerder can still find it.
 */
final class DeletePlanController
{
    public function __invoke(Request $request, string $plan, PlanStore $plans): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $plans->delete($user, $plan) ? new JsonResponse(['ok' => true]) : PlanResponses::notFound();
    }
}
