<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\AiConnector\Endpoints;
use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanStore;
use App\Domains\Quotes\Installation\InstallationInput;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteData;
use App\Domains\Quotes\QuoteDrafts;
use App\Domains\Quotes\QuoteFromPlan;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Settings\Modules;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderRefused;

/**
 * plan_omzetten: a stored plan (from plan_maken) to a CONCEPT quote of the kind Installatie (material and work wait in
 * "Nog in te delen", ADR 0172) or a new work order (steps with hours and the material, which reserves stock).
 * Same name, input and answer as the old app (ADR 0070); the lines come from QuoteFromPlan, the same as the button
 * in the planner. Without a customer it asks back first; nothing is sent.
 *
 * @phpstan-import-type Part from InstallationInput
 */
final class ConvertPlanTool implements McpTool
{
    /** At most this many steps and material lines on one work order (as maak_concept_werkorder). */
    private const int MAX_ORDER_ITEMS = 100;

    public function __construct(
        private readonly PlanStore $plans,
        private readonly QuoteFromPlan $fromPlan,
        private readonly QuoteDrafts $drafts,
        private readonly WorkOrderBook $workOrders,
        private readonly McpLookups $lookups,
        private readonly Modules $modules,
        private readonly AuditLog $audit,
    ) {}

    public function name(): string
    {
        return 'plan_omzetten';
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
        return 'concept';
    }

    public function definition(): array
    {
        return [
            'title' => 'Plan omzetten naar concept-offerte of werkorder',
            'description' => 'Zet een bewaard beregeningsplan (uit plan_maken) om naar een CONCEPT-offerte Installatie (materiaal uit de stuklijst met de prijzen van AquaTech en het werk, als lijst "Nog in te delen" die de medewerker onder installatieposten plaatst) '
                .'of naar een nieuwe werkorder (stappen met uren en het materiaal, dat reserveert voorraad). De gebruiker heeft het plan eerst gecontroleerd. Is iets onduidelijk (geen klant), dan maakt deze tool niets aan maar geeft status "terugvragen": '
                .'stel de vraag aan de gebruiker en roep opnieuw aan (of ookMetOpenPunten=true als de gebruiker bewust zonder klant door wil). Er wordt niets verstuurd; de medewerker controleert alles in AquaTech.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'planId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'description' => 'Id uit plan_maken.'],
                    'naar' => ['type' => 'string', 'enum' => ['offerte', 'werkorder']],
                    'klantId' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Id uit zoek_klant of maak_klant (aanbevolen: dan staan naam en adres goed).'],
                    'klant' => [
                        'type' => 'object', 'description' => 'Alleen als er geen klantId is: de klantgegevens uit het gesprek (zonder adres).',
                        'properties' => ['naam' => ['type' => 'string', 'maxLength' => 200], 'email' => ['type' => 'string', 'maxLength' => 200], 'telefoon' => ['type' => 'string', 'maxLength' => 40]],
                        'additionalProperties' => false,
                    ],
                    'titel' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Standaard de naam van het plan.'],
                    'ookMetOpenPunten' => ['type' => 'boolean', 'description' => 'Alleen true nadat de gebruiker de vragen uit een eerder antwoord heeft beantwoord of bewust zonder klant door wil.'],
                    'ookAlsHetDubbelLijkt' => ['type' => 'boolean', 'description' => 'Alleen true nadat de gebruiker heeft bevestigd dat er echt een tweede offerte of werkorder moet komen.'],
                ],
                'required' => ['planId', 'naar'], 'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        $target = $arguments['naar'] ?? null;
        if ($target !== 'offerte' && $target !== 'werkorder') {
            return ToolResult::error('Kies naar "offerte" of "werkorder".');
        }
        if ($target === 'offerte' && ! ($call->grant->has('offertes.concept') && $call->can('offertes.bewerken'))) {
            return ToolResult::error('Je mag via deze koppeling geen offertes maken (toestemming of recht ontbreekt).');
        }
        if ($target === 'werkorder' && ! ($call->grant->has('werkorders.concept') && $call->can('werkorders.bewerken'))) {
            return ToolResult::error('Je mag via deze koppeling geen werkorders maken (toestemming of recht ontbreekt).');
        }
        $module = $target === 'offerte' ? 'offertes' : 'werkorders';
        if (! $this->modules->isOn($module)) {
            return ToolResult::error('De module '.($target === 'offerte' ? 'Offertes' : 'Werkorders').' staat uit in AquaTech. Zet hem aan in Beheer > Modules.');
        }
        if (! ToolLimits::allow('lezen', $call)) {
            return ToolResult::error(ToolLimits::READS_LIMITED);
        }
        $plan = $this->plans->find($call->user, ToolInput::text($arguments['planId'] ?? null, 64));
        if ($plan === null) {
            return ToolResult::error('Geen plan met dit id gevonden.');
        }

        $customer = null;
        $loose = [];
        $wantedId = ToolInput::text($arguments['klantId'] ?? null, 64);
        if ($wantedId !== '') {
            if (! $call->can('klanten.bewerken')) {
                return ToolResult::error('Je mag in AquaTech geen klantgegevens opzoeken. Geef de klant als tekst op (klant.naam) in plaats van klantId.');
            }
            $customer = $this->lookups->customer($wantedId);
            if ($customer === null || $customer->archived_at !== null) {
                return ToolResult::error('Deze klant bestaat niet (meer). Zoek opnieuw met zoek_klant.');
            }
        } elseif (is_array($arguments['klant'] ?? null)) {
            $given = $arguments['klant'];
            $loose = array_filter([
                'name' => ToolInput::text($given['naam'] ?? null, 200),
                'email' => ToolInput::text($given['email'] ?? null, 200),
                'phone' => ToolInput::text($given['telefoon'] ?? null, 40),
            ], static fn (string $value): bool => $value !== '');
        }
        if ($customer === null && ! isset($loose['name']) && ($arguments['ookMetOpenPunten'] ?? false) !== true) {
            return ToolResult::ok([
                'status' => 'terugvragen', 'aangemaakt' => false,
                'vragen' => [['onderwerp' => 'klant', 'vraag' => "Voor welke klant is deze {$target}? Zoek hem met zoek_klant of maak hem aan met maak_klant."]],
                'melding' => 'Er is nog niets aangemaakt. Leg de vraag voor aan de gebruiker en roep opnieuw aan (of zet ookMetOpenPunten=true als de gebruiker bewust zonder klant door wil).',
            ]);
        }

        $converted = $target === 'offerte' ? $this->fromPlan->parts($plan, $customer?->id) : $this->fromPlan->lines($plan);
        if (isset($converted['problems'])) {
            return ToolResult::error('Dit plan kan niet omgezet worden: '.implode(' ', $converted['problems']), ['problemen' => $converted['problems']]);
        }
        $warnings = $converted['warnings'];
        if (($converted['lines'] ?? []) === [] && ($converted['parts'] ?? []) === []) {
            return ToolResult::error(trim('Het plan bevat geen materiaal of arbeid om om te zetten. '.implode(' ', $warnings)));
        }
        $planTitle = mb_substr($plan->title, 0, 120);
        $name = $customer === null ? ($loose['name'] ?? '') : ($customer->company_name ?? $customer->name);
        $title = ToolInput::text($arguments['titel'] ?? null, 200);
        $title = $title !== '' ? $title : ($planTitle !== '' ? $planTitle : ($name !== '' ? "Beregening {$name}" : 'Beregening'));
        $sourceNote = 'Gemaakt via de AI-koppeling uit het plan "'.($planTitle !== '' ? $planTitle : $plan->id).'": controleer regels en aantallen.';
        $planLink = PlanMakenTool::link($plan->id);
        $anyway = ($arguments['ookAlsHetDubbelLijkt'] ?? false) === true;

        return isset($converted['parts'])
            ? $this->quote($plan, $customer, $loose, $title, $converted['parts'], $converted['summary'], $warnings, $sourceNote, $planLink, $anyway, $call)
            : $this->workOrder($plan, $customer, $loose, $title, $converted['lines'], $warnings, $sourceNote, $planLink, $anyway, $call);
    }

    /**
     * @param  array{name?: string, email?: string, phone?: string}  $loose
     * @param  list<Part>  $parts
     * @param  array<string, mixed>  $summary
     * @param  list<string>  $warnings
     * @return array<string, mixed>
     */
    private function quote(Plan $plan, ?Customer $customer, array $loose, string $title, array $parts, array $summary, array $warnings, string $sourceNote, string $planLink, bool $anyway, McpCall $call): array
    {
        if (! ToolLimits::allow('offerte', $call) || ! ToolLimits::allow('offerte-dag', $call)) {
            return ToolResult::error('Te veel offertes via de AI-koppeling in korte tijd. Probeer het later opnieuw.');
        }
        // A quote only hangs on an approved plan (as in the app); otherwise it stands apart from the plan.
        $approved = $plan->review_status === Plan::APPROVED;
        $extra = [
            'internal_note' => mb_substr(implode("\n", [$sourceNote, ...$warnings]), 0, 2000), 'kind' => Quote::INSTALLATION,
            'installation' => ['unplaced' => $parts, 'plan' => QuoteFromPlan::quantities($parts)],
        ];
        if ($approved) {
            $extra += ['plan_id' => $plan->id, 'plan_title' => $plan->title];
        }
        try {
            $made = DuplicateDraft::guard($call, Quote::query()->whereNull('deleted_at'), $title, $customer?->id, $customer === null ? ($loose['name'] ?? '') : '', $anyway,
                fn (): Quote => $this->drafts->concept($customer, $loose, $title, null, [], $call->user, 'plan', $extra));
        } catch (QuoteRefused $refused) {
            return ToolResult::error($refused->getMessage());
        }
        $quote = $made['record'];
        if ($made['duplicate']) {
            return DuplicateDraft::askBack('offerte', (string) $quote->number);
        }

        return ToolResult::ok([
            'offerteId' => $quote->id, 'nummer' => $quote->number, 'status' => 'concept', 'link' => Endpoints::url('/app/offertes/'.rawurlencode($quote->id)), 'planLink' => $planLink,
            'nogInTeDelen' => count($parts), 'bedragNogInTeDelenExclBtw' => ToolInput::euros(QuoteData::unplacedCents($quote)),
            'samenvatting' => $summary, 'aandachtspunten' => $warnings, 'aanPlanGekoppeld' => $approved,
            ...($customer === null ? ['let_op' => 'Niet gekoppeld aan een klant: het adres ontbreekt. Maak of zoek de klant en kies hem in de offerte.'] : []),
            ...($approved ? [] : ['let_op_plan' => 'Het plan is nog niet goedgekeurd, dus de offerte is niet aan het plan gekoppeld. Laat het plan in de Beregeningsplanner goedkeuren als dat nodig is.']),
            'melding' => 'De offerte (soort Installatie) staat als concept klaar. Materiaal en werk uit het plan staan onder "Nog in te delen": de medewerker plaatst ze in AquaTech onder installatieposten; tot dan is het totaal van de offerte 0. Controleer en verstuur hem in AquaTech.',
        ]);
    }

    /**
     * @param  array{name?: string, email?: string, phone?: string}  $loose
     * @param  list<array{section: string, article_id?: string|null, code?: string|null, description: string, quantity_hundredths: int, unit?: string|null, unit_price_cents: int, vat_rate: int}>  $lines
     * @param  list<string>  $warnings
     * @return array<string, mixed>
     */
    private function workOrder(Plan $plan, ?Customer $customer, array $loose, string $title, array $lines, array $warnings, string $sourceNote, string $planLink, bool $anyway, McpCall $call): array
    {
        if (! ToolLimits::allow('werkorder', $call) || ! ToolLimits::allow('werkorder-dag', $call)) {
            return ToolResult::error('Te veel werkorders via de AI-koppeling in korte tijd. Probeer het later opnieuw.');
        }
        $steps = [];
        $materials = [];
        $skipped = [];
        foreach ($lines as $line) {
            $quantity = $line['quantity_hundredths'] / 100;
            if ($line['section'] === 'arbeid') {
                $steps[] = ['phase' => 'uitvoering', 'title' => mb_substr($line['description'], 0, 300), 'hours' => $quantity];
            } elseif ($line['section'] === 'materiaal') {
                // Only an own article without sub-items can reserve stock; the rest stays on the note.
                if (($line['article_id'] ?? null) === null || ($line['code'] ?? null) === null) {
                    $skipped[] = ($line['code'] ?? $line['description'])." ({$quantity})";

                    continue;
                }
                $materials[] = ['code' => $line['code'], 'description' => $line['description'], 'quantity_hundredths' => $line['quantity_hundredths'], 'unit' => ($line['unit'] ?? '') !== '' ? $line['unit'] : 'st'];
            }
        }
        $steps = array_slice($steps, 0, self::MAX_ORDER_ITEMS);
        if (count($materials) > self::MAX_ORDER_ITEMS) {
            $skipped[] = (count($materials) - self::MAX_ORDER_ITEMS).' materiaalregels (te veel voor één werkorder)';
            $materials = array_slice($materials, 0, self::MAX_ORDER_ITEMS);
        }
        $customerFields = $customer === null
            ? ['name' => $loose['name'] ?? '', 'contact' => '', 'address' => '', 'email' => $loose['email'] ?? '', 'phone' => $loose['phone'] ?? '']
            : [
                'name' => $customer->company_name ?? $customer->name, 'contact' => $customer->company_name === null ? '' : $customer->name,
                'address' => (string) ($customer->address ?? ''), 'email' => (string) ($customer->email ?? ''), 'phone' => (string) ($customer->phone ?? ''),
            ];
        $internalNote = implode("\n", [$sourceNote, ...($customerFields['name'] === '' ? ['Geen klant gekoppeld.'] : []), ...($skipped !== [] ? ['Niet op de werkorder gezet: '.implode(', ', $skipped).'.'] : []), ...$warnings]);
        try {
            $made = DuplicateDraft::guard($call, WorkOrder::query()->whereNull('deleted_at'), $title, $customer?->id, $customerFields['name'], $anyway,
                fn (): WorkOrder => $this->workOrders->standalone([
                    'title' => $title, 'customer' => $customerFields, 'customer_id' => $customer?->id,
                    'instructions' => 'Uitvoering beregeningsplan. Plan: '.$planLink,
                    'internal_note' => mb_substr($internalNote, 0, 2000), 'data' => ['steps' => $steps, 'materials' => $materials],
                ], $call->user));
        } catch (WorkOrderRefused $refused) {
            return ToolResult::error($refused->getMessage());
        }
        $workOrder = $made['record'];
        if ($made['duplicate']) {
            return DuplicateDraft::askBack('werkorder', (string) $workOrder->number);
        }
        $this->audit->record('werkorder_concept_via_ai', $call->user->id, ['werkorder' => $workOrder->number, 'stappen' => count($steps), 'materiaal' => count($materials), 'plan' => $plan->id, 'via' => 'plan']);

        return ToolResult::ok([
            'werkorderId' => $workOrder->id, 'nummer' => $workOrder->number, 'status' => $workOrder->status,
            'link' => Endpoints::url('/app/werkorders/'.rawurlencode($workOrder->id)), 'planLink' => $planLink,
            'stappen' => count($steps), 'materiaalregels' => count($materials), 'nietOpDeWerkorder' => $skipped, 'aandachtspunten' => $warnings,
            'melding' => 'De werkorder staat klaar (niet ingepland, geen uitvoerder) en het materiaal is gereserveerd. Controleer stappen en materiaal in AquaTech.',
        ]);
    }
}
