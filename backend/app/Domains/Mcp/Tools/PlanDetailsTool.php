<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpCall;
use App\Domains\Planner\PlanKernel;
use App\Domains\Planner\PlannerData;
use App\Domains\Planner\PlanStore;

/**
 * plan_details: the summary of an existing plan (areas, sprinklers, zones, bill of materials with prices, points of
 * attention), with the same planner core and the current assortment of the organisation (ADR 0075).
 */
final class PlanDetailsTool implements McpTool
{
    public function __construct(private readonly PlanKernel $kernel, private readonly PlannerData $data, private readonly PlanStore $plans) {}

    public function name(): string
    {
        return 'plan_details';
    }

    public function scopes(): array
    {
        return ['plannen.concept'];
    }

    public function rights(): array
    {
        return ['plannen.inzien'];
    }

    public function kind(): string
    {
        return 'lezen';
    }

    public function definition(): array
    {
        return [
            'title' => 'Beregeningsplan bekijken',
            'description' => 'Geeft de samenvatting van een bestaand plan: vlakken, sproeiers, zones, stuklijst met prijzen en aandachtspunten. Alleen eigen plannen (of alle met het recht plannen.alle).',
            'inputSchema' => ['type' => 'object', 'properties' => ['planId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64]], 'required' => ['planId'], 'additionalProperties' => false],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        if (! ToolLimits::allow('lezen', $call)) {
            return ToolResult::error(ToolLimits::READS_LIMITED);
        }
        $plan = $this->plans->find($call->user, ToolInput::text($arguments['planId'] ?? null, 64));
        if ($plan === null) {
            return ToolResult::error('Geen plan met dit id gevonden.');
        }
        $summary = $this->kernel->summarize($plan->data, $this->data);
        $problems = PlanMakenTool::problems($summary);
        if ($problems !== null) {
            return ToolResult::error('Dit plan kan niet samengevat worden: '.implode(' ', $problems), ['problemen' => $problems]);
        }

        return ToolResult::ok(['planId' => $plan->id, 'status' => $plan->review_status, 'link' => PlanMakenTool::link($plan->id), ...$summary]);
    }
}
