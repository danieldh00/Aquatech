<?php

namespace App\Domains\WorkOrders;

use App\Domains\Planner\PlanWorkOrderSource;
use Illuminate\Container\Attributes\Bind;

/**
 * What Werkorders needs from the Beregeningsplanner: the zones, the design and the nozzle settings of a stored plan
 * (computed by the planner core). Werkorders never reads the plan tables itself.
 */
#[Bind(PlanWorkOrderSource::class)]
interface PlanSource
{
    /**
     * The layout of the plan, or null when there is no such plan in this organisation; `problems` when the core could not run.
     *
     * @return array{title: string, zones: list<array<string, mixed>>, design: array<string, mixed>|null, heads: list<array<string, mixed>>, warnings: list<string>}|array{problems: list<string>}|null
     */
    public function zones(string $planId): ?array;
}
