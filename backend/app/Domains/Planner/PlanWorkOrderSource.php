<?php

namespace App\Domains\Planner;

use App\Domains\WorkOrders\PlanSource;
use Illuminate\Support\Str;

/**
 * What Werkorders reads from the planner (ADR 0075, 0080): the zone layout and nozzle settings of a stored plan, from the
 * same core as the planner screen. A work order shows the plan of its quote, whoever drew it, so this is not limited to
 * the plans of one user; the organisation is the only boundary. A deleted plan is gone from the lists, not from the work order.
 */
final class PlanWorkOrderSource implements PlanSource
{
    public function __construct(private readonly PlanKernel $kernel, private readonly PlannerData $data) {}

    public function zones(string $planId): ?array
    {
        if (! Str::isUuid($planId)) {
            return null;
        }
        $plan = Plan::query()->select(Plan::COLUMNS)->whereKey($planId)->first();
        if ($plan === null) {
            return null;
        }
        $result = $this->kernel->workOrderZones($plan->data, $this->data);
        if (isset($result['problems'])) {
            /** @var list<string> $problems */
            $problems = $result['problems'];

            return ['problems' => $problems];
        }

        /** @var array{zones: list<array<string, mixed>>, design: array<string, mixed>|null, heads: list<array<string, mixed>>, warnings: list<string>} $result */
        return ['title' => $plan->title, ...$result];
    }

    public function drawing(string $planId): ?array
    {
        $plan = Str::isUuid($planId) ? Plan::query()->select(Plan::COLUMNS)->whereKey($planId)->first() : null;

        return $plan === null ? null : PlanDrawing::of($plan->data);
    }
}
