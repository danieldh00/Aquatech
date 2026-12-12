<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\PlanHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * The drawing at one step of the timeline, to open as a copy in the planner. Only for beheer.
 */
final class PlanSnapshotController
{
    public function __invoke(string $plan, string $entry): JsonResponse
    {
        $snapshot = Str::isUuid($plan) && Str::isUuid($entry)
            ? PlanHistory::query()->select(['id', 'snapshot'])->where('plan_id', $plan)->whereKey($entry)->first()?->snapshot
            : null;

        return $snapshot === null ? PlanResponses::notFound() : new JsonResponse(['data' => $snapshot], 200, ['Cache-Control' => 'no-store']);
    }
}
