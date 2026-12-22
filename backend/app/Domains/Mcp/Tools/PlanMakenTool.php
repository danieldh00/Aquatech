<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\AiConnector\Endpoints;
use App\Domains\Audit\AuditLog;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;
use App\Domains\Planner\PlanKernel;
use App\Domains\Planner\PlannerData;
use App\Domains\Planner\PlanStore;

/**
 * plan_maken: builds an irrigation plan from the areas the AI read from a drawing and saves it as a concept (ADR 0075).
 * The calculation is the planner core (sprinklers, zones, bill of materials); the AI never invents sprinklers or
 * articles. Same name, input and answer as in the old application (hub/backend/src/mcp/mcp-tools-plan.js).
 */
final class PlanMakenTool implements McpTool
{
    public function __construct(
        private readonly PlanKernel $kernel,
        private readonly PlannerData $data,
        private readonly PlanStore $plans,
        private readonly McpLookups $lookups,
        private readonly AuditLog $audit,
    ) {}

    public function name(): string
    {
        return 'plan_maken';
    }

    public function scopes(): array
    {
        return ['plannen.concept'];
    }

    public function rights(): array
    {
        return ['plannen.bewerken'];
    }

    public function kind(): string
    {
        return 'concept';
    }

    public function definition(): array
    {
        $point = ['type' => 'object', 'properties' => ['x' => ['type' => 'number'], 'y' => ['type' => 'number']], 'required' => ['x', 'y'], 'additionalProperties' => false];

        return [
            'title' => 'Beregeningsplan maken',
            'description' => 'Maakt een beregeningsplan als CONCEPT in de Beregeningsplanner uit de vlakken die jij uit een tekening of foto hebt gelezen. Geef elk vlak als soort '
                .'(lawn gazon, bed border, hedge haag, planter plantenbak, dry moet droog blijven zoals huis of terras, wet mag nat worden) met hoekpunten in METERS in een eigen assenstelsel '
                .'(x naar rechts, y naar beneden; gebruik de maatvoering of de schaal van de tekening, schat niet stilzwijgend). AquaTech plaatst zelf de sproeiers, deelt de zones in en rekent de stuklijst met de prijzen uit de voorraad; '
                .'jij verzint geen sproeiers of artikelen. Het antwoord bevat vlakken, aantallen, zones, stuklijst en aandachtspunten: laat de gebruiker dat controleren en pas zo nodig de vlakken aan; roep dan opnieuw aan met dezelfde planId om het plan bij te werken. '
                .'Zonder druk en debiet (kraan) vraagt de tool terug; de gebruiker kent die vaak niet, dan mag ookMetAannames=true (3,5 bar, 2,0 m³/u).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'naam' => ['type' => 'string', 'maxLength' => 120, 'description' => 'Naam van het plan, bijvoorbeeld "Tuin Jansen".'],
                    'klantId' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Id van de klant uit zoek_klant (vult klantnaam en adres in; alleen met het recht klanten).'],
                    'klantNaam' => ['type' => 'string', 'maxLength' => 120],
                    'adres' => ['type' => 'string', 'maxLength' => 200],
                    'vlakken' => [
                        'type' => 'array', 'minItems' => 1, 'maxItems' => 40,
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'soort' => ['type' => 'string', 'enum' => ['lawn', 'bed', 'hedge', 'planter', 'wet', 'dry']],
                                'naam' => ['type' => 'string', 'maxLength' => 60],
                                'punten' => ['type' => 'array', 'minItems' => 3, 'maxItems' => 60, 'items' => $point],
                            ],
                            'required' => ['soort', 'punten'], 'additionalProperties' => false,
                        ],
                    ],
                    'elementen' => [
                        'type' => 'array', 'maxItems' => 12,
                        'description' => 'Alleen als op de tekening staat waar de wateraansluiting (source), beregeningscomputer (controller), ventielkast (valvebox) of een tappunt (outlet) zit; anders zet AquaTech ze zelf.',
                        'items' => ['type' => 'object', 'properties' => ['soort' => ['type' => 'string', 'enum' => ['source', 'controller', 'valvebox', 'outlet']], 'x' => ['type' => 'number'], 'y' => ['type' => 'number']], 'required' => ['soort', 'x', 'y'], 'additionalProperties' => false],
                    ],
                    'druk' => ['type' => 'number', 'minimum' => 0.5, 'maximum' => 10, 'description' => 'Waterdruk aan de kraan in bar (dynamisch).'],
                    'debiet' => ['type' => 'number', 'minimum' => 0.2, 'maximum' => 30, 'description' => 'Beschikbaar debiet aan de kraan in m³/u.'],
                    'sproeiertype' => ['type' => 'string', 'enum' => ['auto', 'rotator', 'spray', 'rotor'], 'default' => 'auto'],
                    'methodes' => ['type' => 'object', 'description' => 'Beregening per soort beplanting: bed, hedge, planter = dripline, drippers of none.', 'additionalProperties' => ['type' => 'string']],
                    'planId' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Id van een eerder gemaakt plan om bij te werken (alleen eigen plannen, of alle met het recht plannen.alle).'],
                    'ookMetAannames' => ['type' => 'boolean', 'description' => 'Alleen true nadat de gebruiker heeft gezegd dat druk en debiet onbekend zijn of dat de aannames goed zijn.'],
                ],
                'required' => ['vlakken'], 'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        $customerName = ToolInput::text($arguments['klantNaam'] ?? null, 120);
        $address = ToolInput::text($arguments['adres'] ?? null, 200);
        $wantedId = ToolInput::text($arguments['klantId'] ?? null, 64);
        if ($wantedId !== '') {
            if (! $call->can('klanten.bewerken')) {
                return ToolResult::error('Je mag in AquaTech geen klantgegevens opzoeken. Geef de klant als tekst op (klantNaam en adres) in plaats van klantId.');
            }
            $customer = $this->lookups->customer($wantedId);
            if ($customer === null || $customer->archived_at !== null) {
                return ToolResult::error('Deze klant bestaat niet (meer). Zoek opnieuw met zoek_klant.');
            }
            $customerName = $customer->company_name ?: $customer->name;
            $address = $address !== '' ? $address : FindCustomerTool::address($customer->address);
        }
        if ((($arguments['druk'] ?? null) === null || ($arguments['debiet'] ?? null) === null) && ($arguments['ookMetAannames'] ?? null) !== true) {
            return ToolResult::ok([
                'status' => 'terugvragen', 'aangemaakt' => false,
                'vragen' => [['onderwerp' => 'kraan', 'vraag' => 'Wat zijn de waterdruk (bar) en het debiet (m³/u) aan de kraan? De gebruiker kan dat meten met een emmer en een manometer; weet hij het niet, dan gaat het plan uit van 3,5 bar en 2,0 m³/u.']],
                'melding' => 'Er is nog geen plan gemaakt. Leg de vraag voor aan de gebruiker en roep opnieuw aan (met druk en debiet, of met ookMetAannames=true).',
            ]);
        }
        // Counted only now: asking back or a refused customer costs no plan of the hour (each calculation does).
        if (! ToolLimits::allow('plan', $call)) {
            return ToolResult::error('Te veel plannen dit uur via de AI-koppeling (hoogstens '.ToolLimits::PLANS_PER_HOUR.'). Probeer het later opnieuw of werk in de Beregeningsplanner.');
        }
        $input = array_intersect_key($arguments, array_flip(['naam', 'vlakken', 'elementen', 'druk', 'debiet', 'sproeiertype', 'methodes']));
        $built = $this->kernel->build([...$input, 'klantNaam' => $customerName, 'adres' => $address], $this->data);
        $problems = self::problems($built);
        if ($problems !== null) {
            return ToolResult::error('Het plan kon niet gemaakt worden: '.implode(' ', $problems), ['problemen' => $problems]);
        }
        /** @var array<string, mixed> $state */
        $state = is_array($built['state'] ?? null) ? $built['state'] : [];
        /** @var array<string, mixed> $report */
        $report = is_array($built['report'] ?? null) ? $built['report'] : [];
        $planId = ToolInput::text($arguments['planId'] ?? null, 64);
        $plan = $this->plans->save($call->user, $planId !== '' ? $planId : null, $state, 'ai');
        if ($plan === null) {
            return ToolResult::error('Dit plan bestaat niet (meer) of is van een ander. Maak een nieuw plan zonder planId.');
        }
        $areas = is_array($report['vlakken'] ?? null) ? count($report['vlakken']) : 0;
        $sprinklers = is_array($report['sproeiers'] ?? null) && is_int($report['sproeiers']['totaal'] ?? null) ? $report['sproeiers']['totaal'] : 0;
        $this->audit->record('planner.plan_via_ai', $call->user->id, ['target' => $plan->id, 'bijgewerkt' => $planId !== '', 'vlakken' => $areas, 'sproeiers' => $sprinklers, 'via' => 'ai-koppeling']);

        return ToolResult::ok([
            'planId' => $plan->id, 'status' => 'concept', 'bijgewerkt' => $planId !== '', 'link' => self::link($plan->id), ...$report,
            'melding' => 'Het plan staat als concept in AquaTech. Laat de gebruiker het verslag controleren (vlakken, aantallen, aandachtspunten) en kijk het plan na in de Beregeningsplanner voordat er een offerte of werkorder van komt.',
        ]);
    }

    /** Link to the plan in the planner. */
    public static function link(string $planId): string
    {
        return Endpoints::url('/app/beregening/?plan='.rawurlencode($planId));
    }

    /**
     * The sentences of a refused calculation, or null when it worked.
     *
     * @param  array<string, mixed>  $answer
     * @return list<string>|null
     */
    public static function problems(array $answer): ?array
    {
        if (! is_array($answer['problems'] ?? null)) {
            return null;
        }

        return array_values(array_map(static fn (mixed $problem): string => is_string($problem) ? $problem : '', $answer['problems']));
    }
}
