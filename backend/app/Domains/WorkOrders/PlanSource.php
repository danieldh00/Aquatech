<?php

namespace App\Domains\WorkOrders;

use App\Domains\Planner\PlanDrawing;
use App\Domains\Planner\PlanWorkOrderSource;
use Illuminate\Container\Attributes\Bind;

/**
 * What Werkorders needs from the Beregeningsplanner: the zones, the design and the nozzle settings of a stored plan
 * (computed by the planner core), and its drawing. Werkorders never reads the plan tables itself.
 *
 * @phpstan-import-type Drawing from PlanDrawing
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

    /**
     * The drawing of the plan as geometry, or null when there is no such plan or nothing was drawn.
     *
     * @return Drawing|null
     */
    public function drawing(string $planId): ?array;
}
