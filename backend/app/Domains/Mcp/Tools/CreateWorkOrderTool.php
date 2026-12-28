<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\AiConnector\Endpoints;
use App\Domains\Audit\AuditLog;
use App\Domains\Mcp\ArticleCatalogue;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderRefused;

/**
 * maak_concept_werkorder: a work order without a quote with status Nieuw (not planned, no assignee), with steps and
 * material (only existing article codes; the material is reserved). Unclear input asks back first. Only what is visible
 * and correctable in the app (ADR 0065, ADR 0080).
 */
final class CreateWorkOrderTool implements McpTool
{
    private const int MAX_ITEMS = 100;

    public function __construct(
        private readonly WorkOrderBook $book,
        private readonly ArticleCatalogue $catalogue,
        private readonly McpLookups $lookups,
        private readonly AuditLog $audit,
    ) {}

    public function name(): string
    {
        return 'maak_concept_werkorder';
    }

    public function scopes(): array
    {
        return ['werkorders.concept'];
    }

    public function rights(): array
    {
        return ['werkorders.bewerken'];
    }

    public function kind(): string
    {
        return 'concept';
    }

    public function definition(): array
    {
        return [
            'title' => 'Concept-werkorder maken',
            'description' => 'Maakt een werkorder zonder offerte aan met status Nieuw: niet ingepland en zonder uitvoerder (de planner plant hem in AquaTech). '
                .'Voor een klus die niet uit een offerte komt, bijvoorbeeld onderhoud of een reparatie. Is iets onduidelijk (klant, artikel, subartikel), dan maakt deze tool niets aan '
                .'maar geeft status "terugvragen" met vragen: stel die aan de gebruiker, pas de invoer aan en roep opnieuw aan. Alleen als de gebruiker bewust met open punten door wil: ookMetOpenPunten=true. '
                .'Artikelen op de werkorder reserveren voorraad; de medewerker kan alles in AquaTech aanpassen.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'klantId' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Id uit zoek_klant of maak_klant (aanbevolen: dan staan naam en werkadres goed).'],
                    'klant' => [
                        'type' => 'object', 'description' => 'Alleen als er geen klantId is: de klantgegevens uit het gesprek (zonder adres).',
                        'properties' => ['naam' => ['type' => 'string', 'maxLength' => 200], 'email' => ['type' => 'string', 'maxLength' => 200], 'telefoon' => ['type' => 'string', 'maxLength' => 40]],
                        'additionalProperties' => false,
                    ],
                    'titel' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Bijv. "Winterklaar maken beregening".'],
                    'instructies' => ['type' => 'string', 'maxLength' => 4000, 'description' => 'Wat er moet gebeuren en wat de monteur moet weten.'],
                    'stappen' => [
                        'type' => 'array', 'maxItems' => self::MAX_ITEMS, 'description' => 'De uit te voeren stappen met geplande uren.',
                        'items' => ['type' => 'object', 'properties' => ['titel' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 300], 'uren' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1000]], 'required' => ['titel'], 'additionalProperties' => false],
                    ],
                    'materiaal' => [
                        'type' => 'array', 'maxItems' => self::MAX_ITEMS, 'description' => 'Het benodigde materiaal (wordt gereserveerd in de voorraad).',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'artikelcode' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 40, 'description' => 'Code uit zoek_artikelen (bij een artikel met subartikelen de code van het subartikel).'],
                                'aantal' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 100000],
                            ],
                            'required' => ['artikelcode', 'aantal'], 'additionalProperties' => false,
                        ],
                    ],
                    'ookMetOpenPunten' => ['type' => 'boolean', 'description' => 'Alleen true nadat de gebruiker de vragen uit een eerder antwoord (status "terugvragen") heeft beantwoord of bewust met open punten door wil.'],
                    'ookAlsHetDubbelLijkt' => ['type' => 'boolean', 'description' => 'Alleen true nadat de gebruiker heeft bevestigd dat er echt een tweede werkorder moet komen.'],
                ],
                'required' => ['titel'], 'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        $off = WorkOrderTarget::moduleOff();
        if ($off !== null) {
            return $off;
        }
        $title = trim((string) preg_replace('/\s+/u', ' ', ToolInput::text($arguments['titel'] ?? null, 200)));
        if ($title === '') {
            return ToolResult::error('Geef een titel voor de werkorder.');
        }
        $rawSteps = is_array($arguments['stappen'] ?? null) ? array_values($arguments['stappen']) : [];
        $rawMaterials = is_array($arguments['materiaal'] ?? null) ? array_values($arguments['materiaal']) : [];
        if (count($rawSteps) > self::MAX_ITEMS || count($rawMaterials) > self::MAX_ITEMS) {
            return ToolResult::error('Hoogstens '.self::MAX_ITEMS.' stappen en '.self::MAX_ITEMS.' materiaalregels.');
        }

        $customer = ['name' => '', 'contact' => '', 'address' => '', 'email' => '', 'phone' => ''];
        $customerId = null;
        $wantedId = ToolInput::text($arguments['klantId'] ?? null, 64);
        if ($wantedId !== '') {
            // The customer card (address, e-mail, phone) is for staff with the right klanten; others give the customer as text.
            if (! $call->can('klanten.bewerken')) {
                return ToolResult::error('Je mag in AquaTech geen klantgegevens opzoeken. Geef de klant als tekst op (klant.naam) in plaats van klantId.');
            }
            $found = $this->lookups->customer($wantedId);
            if ($found === null || $found->archived_at !== null) {
                return ToolResult::error('Deze klant bestaat niet (meer). Zoek opnieuw met zoek_klant.');
            }
            $customerId = $found->id;
            $company = (string) ($found->company_name ?? '');
            $customer = [
                'name' => $company !== '' ? $company : $found->name, 'contact' => $company !== '' ? $found->name : '',
                'address' => (string) ($found->address ?? ''), 'email' => (string) ($found->email ?? ''), 'phone' => (string) ($found->phone ?? ''),
            ];
        } elseif (is_array($arguments['klant'] ?? null)) {
            $given = $arguments['klant'];
            $customer = [...$customer, 'name' => ToolInput::text($given['naam'] ?? null, 200), 'email' => ToolInput::text($given['email'] ?? null, 200), 'phone' => ToolInput::text($given['telefoon'] ?? null, 40)];
        }

        $questions = [];
        if ($customer['name'] === '') {
            $questions[] = ['onderwerp' => 'klant', 'vraag' => 'Voor welke klant is de werkorder? Zoek hem met zoek_klant of maak hem aan met maak_klant.'];
        }
        $steps = [];
        foreach ($rawSteps as $index => $raw) {
            $stepTitle = ToolInput::text(is_array($raw) ? ($raw['titel'] ?? null) : null, 300);
            if ($stepTitle === '') {
                return ToolResult::error('Stap '.($index + 1).': geef een titel.');
            }
            $hours = is_array($raw) && is_numeric($raw['uren'] ?? null) ? (float) $raw['uren'] : 0.0;
            if ($hours < 0 || $hours > 1000) {
                return ToolResult::error('Stap '.($index + 1).': geef een geldig aantal uren.');
            }
            $steps[] = ['phase' => 'uitvoering', 'title' => $stepTitle, 'hours' => $hours];
        }
        $materials = [];
        $notes = [];
        foreach ($rawMaterials as $index => $raw) {
            $code = ToolInput::text(is_array($raw) ? ($raw['artikelcode'] ?? null) : null, 40);
            $quantity = is_array($raw) && is_numeric($raw['aantal'] ?? null) ? (float) $raw['aantal'] : 0.0;
            if ($code === '') {
                return ToolResult::error('Materiaalregel '.($index + 1).': geef een artikelcode.');
            }
            if ($quantity <= 0 || $quantity > 100000) {
                return ToolResult::error('Materiaalregel '.($index + 1).': geef een aantal groter dan nul.');
            }
            $match = $this->catalogue->find($code);
            if ($match === null) {
                $questions[] = ['regel' => $index + 1, 'vraag' => "Artikelcode {$code} bestaat niet. Zoek het juiste artikel met zoek_artikelen en vraag de gebruiker welk artikel bedoeld is."];
                $notes[] = "Materiaal {$code} ({$quantity}) niet gevonden: niet op de werkorder gezet";

                continue;
            }
            if ($match['is_group']) {
                $questions[] = ['regel' => $index + 1, 'vraag' => $match['article']['code'].' heeft subartikelen: welke maat/kleur is nodig? Gebruik de code van het subartikel.'];
                $notes[] = 'Materiaal '.$match['article']['code']." ({$quantity}) heeft een maat/subartikel nodig: niet op de werkorder gezet";

                continue;
            }
            $article = $match['article'];
            $materials[] = ['code' => $article['code'], 'description' => $article['name'] !== '' ? $article['name'] : $article['code'], 'quantity_hundredths' => (int) round($quantity * 100), 'unit' => $article['unit'] !== '' ? $article['unit'] : 'st'];
        }
        if ($questions !== [] && ($arguments['ookMetOpenPunten'] ?? false) !== true) {
            // Asking back counts against the read limit, so an AI that keeps asking does not go on for ever.
            if (! ToolLimits::allow('lezen', $call)) {
                return ToolResult::error(ToolLimits::READS_LIMITED);
            }

            return ToolResult::ok(['status' => 'terugvragen', 'aangemaakt' => false, 'vragen' => $questions,
                'melding' => 'Er is nog niets aangemaakt. Leg de vragen voor aan de gebruiker, pas de invoer aan en roep opnieuw aan (of zet ookMetOpenPunten=true als de gebruiker bewust met open punten door wil).']);
        }
        if (! ToolLimits::allow('werkorder', $call) || ! ToolLimits::allow('werkorder-dag', $call)) {
            return ToolResult::error('Te veel werkorders via de AI-koppeling in korte tijd. Probeer het later opnieuw.');
        }
        $internalNote = implode("\n", ['Aangemaakt via de AI-koppeling: controleer stappen en materiaal.', ...($customer['name'] === '' ? ['Geen klant gekoppeld.'] : []), ...$notes]);
        try {
            $made = DuplicateDraft::guard($call, WorkOrder::query()->whereNull('deleted_at'), $title, $customerId, $customer['name'], ($arguments['ookAlsHetDubbelLijkt'] ?? false) === true,
                fn (): WorkOrder => $this->book->standalone([
                    'title' => $title, 'customer' => $customer, 'customer_id' => $customerId, 'instructions' => ToolInput::text($arguments['instructies'] ?? null, 4000),
                    'internal_note' => $internalNote, 'data' => ['steps' => $steps, 'materials' => $materials],
                ], $call->user));
        } catch (WorkOrderRefused $refused) {
            return ToolResult::error($refused->getMessage());
        }
        $workOrder = $made['record'];
        if ($made['duplicate']) {
            return DuplicateDraft::askBack('werkorder', (string) $workOrder->number);
        }
        $this->audit->record('werkorder_concept_via_ai', $call->user->id, ['werkorder' => $workOrder->number, 'stappen' => count($steps), 'materiaal' => count($materials), 'open_punten' => count($questions)]);

        return ToolResult::ok([
            'werkorderId' => $workOrder->id, 'nummer' => $workOrder->number, 'status' => $workOrder->status,
            'link' => Endpoints::url('/app/werkorders/'.rawurlencode($workOrder->id)),
            'stappen' => count($steps), 'materiaalregels' => count($materials),
            ...($notes !== [] ? ['aandachtspunten' => $notes] : []),
            ...($customerId !== null ? ['klantId' => $customerId] : []),
            ...($customer['name'] === '' ? ['let_op' => 'Geen klant op de werkorder.'] : []),
            ...($customer['name'] !== '' && $customerId === null ? ['let_op_klant' => 'De klant staat alleen als tekst op de werkorder, niet gekoppeld aan een klantrecord. Gebruik klantId uit zoek_klant om te koppelen.'] : []),
            'melding' => 'De werkorder staat klaar met status Nieuw (niet ingepland, geen uitvoerder). Controleer hem in AquaTech en plan hem daar in.',
        ]);
    }
}
