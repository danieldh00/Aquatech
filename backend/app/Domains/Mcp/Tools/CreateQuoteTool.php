<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\AiConnector\Endpoints;
use App\Domains\Mcp\ArticleCatalogue;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteDrafts;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Quotes\QuoteSettings;
use App\Domains\Settings\Modules;
use App\Domains\Stock\PhaseOutLimit;

/**
 * maak_concept_offerte: a quote as CONCEPT (ADR 0070). Prices, VAT and units of articles come from AquaTech, never from
 * the AI. When something is unclear (customer, article, sub-item, price) nothing is made: the answer has status
 * "terugvragen" with questions, unless the user chose to go on with open points. Doubt per line becomes an internal
 * note the customer never sees. Port of maak_concept_offerte in hub/backend/src/mcp/mcp-tools.js: same name and input.
 *
 * @phpstan-type ToolLine array{code: string|null, description: string, quantity_hundredths: int, unit: string, unit_price_cents: int, vat_rate: int, section: string, note: string|null}
 */
final class CreateQuoteTool implements McpTool
{
    public const int MAX_LINES = 60;

    public function __construct(
        private readonly McpLookups $lookups,
        private readonly ArticleCatalogue $articles,
        private readonly QuoteSettings $settings,
        private readonly QuoteDrafts $drafts,
        private readonly Modules $modules,
        private readonly PhaseOutLimit $phaseOut,
    ) {}

    public function name(): string
    {
        return 'maak_concept_offerte';
    }

    public function scopes(): array
    {
        return ['offertes.concept'];
    }

    public function rights(): array
    {
        return ['offertes.bewerken'];
    }

    public function kind(): string
    {
        return 'concept';
    }

    public function definition(): array
    {
        return [
            'title' => 'Concept-offerte maken',
            'description' => 'Maakt een offerte als CONCEPT in AquaTech (niet versturen; de medewerker controleert hem). Prijzen, btw en eenheden van artikelen komen uit AquaTech. '
                .'Is iets onduidelijk (klant, artikel, subartikel, prijs), dan maakt deze tool niets aan maar geeft status "terugvragen" met vragen: stel die aan de gebruiker, '
                .'pas de invoer aan en roep opnieuw aan. Alleen als de gebruiker bewust met open punten door wil: ookMetOpenPunten=true. '
                .'Twijfel=true met een notitie per regel is voor wat de gebruiker zelf onzeker liet; de notitie is intern en de klant ziet hem nooit.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'klantId' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Id uit zoek_klant of maak_klant (aanbevolen: dan staan naam en adres goed).'],
                    'klant' => [
                        'type' => 'object', 'description' => 'Alleen als er geen klantId is: de klantgegevens uit het gesprek (zonder adres).',
                        'properties' => ['naam' => ['type' => 'string', 'maxLength' => 200], 'email' => ['type' => 'string', 'maxLength' => 200], 'telefoon' => ['type' => 'string', 'maxLength' => 40]],
                        'additionalProperties' => false,
                    ],
                    'ookMetOpenPunten' => ['type' => 'boolean', 'description' => 'Alleen true nadat de gebruiker de vragen uit een eerder antwoord (status "terugvragen") heeft beantwoord of bewust wil doorgaan met open punten.'],
                    'ookAlsHetDubbelLijkt' => ['type' => 'boolean', 'description' => 'Alleen true nadat de gebruiker heeft bevestigd dat er echt een tweede offerte moet komen.'],
                    'titel' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Bijv. "Beregening achtertuin".'],
                    'inleiding' => ['type' => 'string', 'maxLength' => 2000, 'description' => 'Korte inleiding voor de klant (optioneel; anders de standaardtekst).'],
                    'regels' => [
                        'type' => 'array', 'minItems' => 1, 'maxItems' => self::MAX_LINES,
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'artikelcode' => ['type' => 'string', 'maxLength' => 40, 'description' => 'Code uit zoek_artikelen (bij een artikel met subartikelen de code van het subartikel).'],
                                'omschrijving' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Verplicht als er geen artikelcode is (bijv. "Sleuf graven en buis leggen").'],
                                'aantal' => ['type' => 'number', 'minimum' => 0, 'maximum' => 100000],
                                'eenheid' => ['type' => 'string', 'maxLength' => 12, 'description' => 'Alleen zonder artikelcode, bijv. "uur", "m" of "post".'],
                                'soort' => ['type' => 'string', 'enum' => ['materiaal', 'arbeid', 'overig'], 'description' => 'Arbeid = uren (uurtarief uit AquaTech).'],
                                'prijsExclBtw' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1000000, 'description' => 'Alleen voor een regel zonder artikelcode die de medewerker met een prijs noemde.'],
                                'twijfel' => ['type' => 'boolean', 'description' => 'true als het artikel of aantal niet zeker is.'],
                                'notitie' => ['type' => 'string', 'maxLength' => 250, 'description' => 'Interne notitie voor de medewerker (waarom twijfel, wat er gezegd is).'],
                            ],
                            'required' => ['aantal'], 'additionalProperties' => false,
                        ],
                    ],
                ],
                'required' => ['regels'], 'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        if (! $this->modules->isOn('offertes')) {
            return ToolResult::error('De module Offertes staat uit in AquaTech. Zet hem aan in Beheer > Modules of maak de offerte op een andere manier.');
        }
        $rawLines = is_array($arguments['regels'] ?? null) ? array_values($arguments['regels']) : [];
        if ($rawLines === []) {
            return ToolResult::error('Geef minstens één regel.');
        }
        if (count($rawLines) > self::MAX_LINES) {
            return ToolResult::error('Hoogstens '.self::MAX_LINES.' regels.');
        }
        $settings = $this->settings->get();

        $customer = null;
        $loose = [];
        $wantedId = ToolInput::text($arguments['klantId'] ?? null, 64);
        if ($wantedId !== '') {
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

        /** @var list<ToolLine> $lines */
        $lines = [];
        $problems = [];
        $questions = [];
        if ($customer === null && ! isset($loose['name'])) {
            $questions[] = ['onderwerp' => 'klant', 'vraag' => 'Voor welke klant is de offerte? Zoek hem met zoek_klant of maak hem aan met maak_klant.'];
        }
        foreach ($rawLines as $index => $raw) {
            $number = $index + 1;
            if (! is_array($raw)) {
                return ToolResult::error("Regel {$number} is ongeldig.");
            }
            $quantity = $raw['aantal'] ?? null;
            if (! is_int($quantity) && ! is_float($quantity) || ! is_finite((float) $quantity) || $quantity < 0 || $quantity > 100000) {
                return ToolResult::error("Regel {$number}: geef een geldig aantal.");
            }
            $line = $this->line($raw, (float) $quantity, $number, $settings, $questions);
            if (is_string($line)) {
                return ToolResult::error($line);
            }
            if ($line['note'] !== null) {
                $problems[] = ['regel' => $number, 'omschrijving' => $line['description'], 'notitie' => $line['note']];
            }
            $lines[] = $line;
        }
        // Of a phased-out article nobody can quote more than there is (Melding: TAK-0589).
        foreach ($this->phaseOut->shortOnLines(array_map(static fn (array $line): array => ['article_id' => null, 'code' => $line['code'], 'quantity_hundredths' => $line['quantity_hundredths']], $lines)) as $short) {
            $questions[] = ['onderwerp' => $short['code'], 'vraag' => PhaseOutLimit::message($short)];
        }

        if ($questions !== [] && ($arguments['ookMetOpenPunten'] ?? false) !== true) {
            // A question back counts toward the read limit, so an AI that keeps asking does not go on without end.
            if (! ToolLimits::allow('lezen', $call)) {
                return ToolResult::error(ToolLimits::READS_LIMITED);
            }

            return ToolResult::ok([
                'status' => 'terugvragen', 'aangemaakt' => false, 'vragen' => $questions,
                'melding' => 'Er is nog niets aangemaakt. Leg de vragen voor aan de gebruiker, pas de invoer aan en roep opnieuw aan (of zet ookMetOpenPunten=true als de gebruiker bewust met open punten door wil).',
            ]);
        }
        if (! ToolLimits::allow('offerte', $call) || ! ToolLimits::allow('offerte-dag', $call)) {
            return ToolResult::error('Te veel offertes via de AI-koppeling in korte tijd. Probeer het later opnieuw.');
        }

        $name = $customer === null ? ($loose['name'] ?? '') : ($customer->company_name ?? $customer->name);
        $title = ToolInput::text($arguments['titel'] ?? null, 200);
        $title = $title !== '' ? $title : ($name !== '' ? "Beregening {$name}" : 'Beregening');
        $intro = ToolInput::text($arguments['inleiding'] ?? null, 2000);
        try {
            $made = DuplicateDraft::guard($call, Quote::query()->whereNull('deleted_at'), $title, $customer?->id, $name, ($arguments['ookAlsHetDubbelLijkt'] ?? false) === true,
                fn (): Quote => $this->drafts->concept($customer, $loose, $title, $intro === '' ? null : $intro, $lines, $call->user, 'ai-koppeling'));
        } catch (QuoteRefused $refused) {
            return ToolResult::error($refused->getMessage());
        }
        $quote = $made['record'];
        if ($made['duplicate']) {
            return DuplicateDraft::askBack('offerte', (string) $quote->number);
        }

        return ToolResult::ok([
            'offerteId' => $quote->id, 'nummer' => $quote->number, 'status' => 'concept', 'link' => Endpoints::url('/app/offertes/'.rawurlencode($quote->id)),
            'totaalExclBtw' => ToolInput::euros($quote->excl_cents), 'totaalInclBtw' => ToolInput::euros($quote->total_cents),
            'regels' => count($lines), 'aandachtspunten' => $problems,
            ...($customer === null ? ['let_op' => 'Niet gekoppeld aan een klant: het adres ontbreekt. Maak of zoek de klant en kies hem in de offerte.'] : []),
            'melding' => 'De offerte staat als concept klaar. Controleer hem in AquaTech en verstuur hem daar zelf.',
        ]);
    }

    /**
     * One line of the quote: an article from the list (price, VAT and unit from AquaTech) or a free line. Unclear
     * points become a note on the line and a question in `$questions`. A string is an error for the whole call.
     *
     * @param  array<array-key, mixed>  $raw
     * @param  array{hourly_rate_cents: int, vat_rate: int}  $settings
     * @param  list<array<string, mixed>>  $questions
     * @return ToolLine|string
     */
    private function line(array $raw, float $quantity, int $number, array $settings, array &$questions): array|string
    {
        $notes = [];
        if (($raw['twijfel'] ?? false) === true) {
            $notes[] = 'AI twijfelt';
        }
        $aiNote = ToolInput::text($raw['notitie'] ?? null, 250);
        if ($aiNote !== '') {
            $notes[] = $aiNote;
        }
        $code = ToolInput::text($raw['artikelcode'] ?? null, 40);
        $section = in_array($raw['soort'] ?? null, ['materiaal', 'arbeid', 'overig'], true) ? (string) $raw['soort'] : null;
        $givenPrice = $raw['prijsExclBtw'] ?? null;
        $givenCents = (is_int($givenPrice) || is_float($givenPrice)) && is_finite((float) $givenPrice) && $givenPrice >= 0 && $givenPrice <= 1000000
            ? (int) round($givenPrice * 100) : null;
        $match = $code === '' ? null : $this->articles->find($code);

        if ($match !== null) {
            $article = $match['article'];
            $isGroup = $match['is_group'];
            $priceCents = $article['price_cents'];
            if ($isGroup) {
                $notes[] = 'Kies de maat (subartikel)';
                $questions[] = ['regel' => $number, 'vraag' => "{$article['code']} heeft subartikelen: welke maat/kleur wil de klant? Gebruik de code van het subartikel."];
            }
            if ($priceCents === null) {
                $notes[] = 'Geen verkoopprijs bekend: prijs invullen';
                if (! $isGroup) {
                    $questions[] = ['regel' => $number, 'vraag' => "{$article['code']} heeft geen verkoopprijs in AquaTech. Welke prijs excl. btw geldt?"];
                }
            }
            if ($givenCents !== null && $givenCents !== ($priceCents ?? 0)) {
                $named = self::money($givenCents);
                $notes[] = "Genoemde prijs € {$named} wijkt af van de artikelprijs";
                $questions[] = ['regel' => $number, 'vraag' => "De genoemde prijs € {$named} wijkt af van de artikelprijs € ".self::money($priceCents ?? 0)." van {$article['code']}. Welke geldt?"];
            }
            $description = $article['name'] !== '' ? $article['name'] : $article['code'];
            $line = [
                'code' => $article['code'], 'description' => $description, 'quantity_hundredths' => (int) round($quantity * 100),
                'unit' => $article['unit'] !== '' ? $article['unit'] : 'st', 'unit_price_cents' => $priceCents ?? 0,
                'vat_rate' => $article['vat_rate'] ?? $settings['vat_rate'], 'section' => $section ?? 'materiaal',
            ];
        } else {
            $description = ToolInput::text($raw['omschrijving'] ?? null, 500);
            if ($description === '' && $code === '') {
                return "Regel {$number}: geef een artikelcode of een omschrijving.";
            }
            if ($code !== '') {
                $notes[] = "Artikelcode {$code} niet gevonden";
                $questions[] = ['regel' => $number, 'vraag' => "Artikelcode {$code} bestaat niet. Zoek het juiste artikel met zoek_artikelen en vraag de gebruiker welk artikel bedoeld is."];
            }
            $unit = ToolInput::text($raw['eenheid'] ?? null, 12);
            $unit = $unit !== '' ? $unit : ($section === 'arbeid' ? 'uur' : 'st');
            $labour = $section === 'arbeid' || preg_match('/^u(ur|ren)?$/i', $unit) === 1;
            if (! $labour && $givenCents === null) {
                $notes[] = 'Prijs nog invullen';
                if ($code === '') {
                    $questions[] = ['regel' => $number, 'vraag' => '"'.mb_substr($description, 0, 60).'" heeft geen artikel en geen prijs. Welk artikel uit zoek_artikelen is het, of welke prijs excl. btw geldt?'];
                }
            }
            $line = [
                'code' => null, 'description' => $description !== '' ? $description : $code, 'quantity_hundredths' => (int) round($quantity * 100), 'unit' => $unit,
                'unit_price_cents' => $givenCents ?? ($labour ? $settings['hourly_rate_cents'] : 0), 'vat_rate' => $settings['vat_rate'],
                'section' => $section ?? ($labour ? 'arbeid' : 'overig'),
            ];
        }
        $note = mb_substr(implode(' · ', $notes), 0, 300);

        return [...$line, 'note' => $note === '' ? null : $note];
    }

    /** Cents as "12.50", as the old tool wrote amounts in its questions. */
    private static function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
