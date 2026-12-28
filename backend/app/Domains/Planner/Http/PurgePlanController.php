<?php

namespace App\Domains\Planner\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Planner\PlanStore;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Removes a plan for good, including the copies and texts in its timeline (AVG request). Only for beheer.
 */
final class PurgePlanController
{
    public function __invoke(Request $request, string $plan, PlanStore $plans, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $plans->purge($plan);
        if ($result === null) {
            return PlanResponses::notFound();
        }
        if ($result === false) {
            return PlanResponses::inUse();
        }
        $audit->record('plan_gewist', $user->id, ['plan' => $plan, 'history' => $result['history']]);

        return new JsonResponse(['ok' => true, ...$result]);
    }
}
