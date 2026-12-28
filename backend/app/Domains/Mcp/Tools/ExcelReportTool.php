<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\AiConnector\Endpoints;
use App\Domains\Audit\AuditLog;
use App\Domains\Mcp\ArticleCatalogue;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;
use App\Domains\Mcp\ReportDownloads;
use App\Domains\Team\SensitiveData;
use App\Domains\WorkOrders\Timesheet;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;

/**
 * maak_rapport_excel: a report as .xlsx with a download link that only works for this user, signed in, for 15 minutes.
 * The timesheet (urenstaat) is the same workbook as in the app (Timesheet).
 */
final class ExcelReportTool implements McpTool
{
    /** Kinds of report and the right each one needs (same as the old application). */
    private const array REPORT_RIGHTS = ['urenstaat' => 'werkorders.inzien', 'openstaande_facturen' => 'facturen.inzien', 'voorraadlijst' => 'voorraad.inzien'];

    /** @var array<string, list<string>> The columns someone without the right does not get. Open invoices need the amounts, so nobody gets those without. */
    private const array SENSITIVE_COLUMNS = [SensitiveData::ARTICLE_PRICE => ['Prijs excl. btw']];

    private const int MAX_ROWS = 5000;

    public function __construct(
        private readonly McpLookups $lookups,
        private readonly ArticleCatalogue $catalogue,
        private readonly ReportDownloads $downloads,
        private readonly XlsxWriter $writer,
        private readonly AuditLog $audit,
        private readonly Timesheet $timesheet,
    ) {}

    public function name(): string
    {
        return 'maak_rapport_excel';
    }

    public function scopes(): array
    {
        return ['rapporten.excel'];
    }

    public function rights(): array
    {
        return ['werkorders.inzien', 'facturen.inzien', 'voorraad.inzien'];
    }

    public function kind(): string
    {
        return 'lezen';
    }

    public function definition(): array
    {
        return [
            'title' => 'Rapport als Excel',
            'description' => 'Maakt een rapport als Excel-bestand (.xlsx) en geeft een downloadlink. De link werkt 15 minuten, alleen voor deze gebruiker en alleen als hij in AquaTech is ingelogd; '
                .'geef de link aan de gebruiker, open hem niet zelf. Soorten: urenstaat (uren en materiaalverbruik over een periode van hooguit 400 dagen; met het recht planning van iedereen, anders alleen de eigen regels), '
                .'openstaande_facturen (alle definitieve, onbetaalde facturen per klant) en voorraadlijst (artikelen met prijs en beschikbare voorraad). Er is geen CSV.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'soort' => ['type' => 'string', 'enum' => array_keys(self::REPORT_RIGHTS)],
                    'van' => ['type' => 'string', 'description' => 'Urenstaat: eerste datum (JJJJ-MM-DD).'],
                    'tot' => ['type' => 'string', 'description' => 'Urenstaat: laatste datum (JJJJ-MM-DD).'],
                ],
                'required' => ['soort'],
                'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        if (! ToolLimits::allow('rapport', $call)) {
            return ToolResult::error('Te veel rapporten dit uur via de AI-koppeling. Probeer het later opnieuw of maak het rapport in AquaTech.');
        }
        $kind = is_string($arguments['soort'] ?? null) && isset(self::REPORT_RIGHTS[$arguments['soort']]) ? $arguments['soort'] : '';
        if ($kind === '') {
            return ToolResult::error('Kies de soort rapport: '.implode(', ', array_keys(self::REPORT_RIGHTS)).'.');
        }
        if (! $call->can(self::REPORT_RIGHTS[$kind])) {
            return ToolResult::error('Je mag dit rapport in AquaTech niet bekijken.');
        }
        $day = McpLookups::today();
        if ($kind === 'urenstaat') {
            $from = ToolInput::text($arguments['van'] ?? null, 10);
            $to = ToolInput::text($arguments['tot'] ?? null, 10);
            if ($from === '' && $to === '') {
                $from = CarbonImmutable::parse($day)->startOfMonth()->toDateString();
                $to = $day;
            }
            if (! Timesheet::validPeriod($from, $to)) {
                return ToolResult::error('Geef een periode met van en tot (JJJJ-MM-DD) van hoogstens '.Timesheet::MAX_DAYS.' dagen.');
            }
            // With the right planning the lines of everyone, otherwise only the own lines (as in the app).
            $result = $this->timesheet->build($from, $to, $call->can('planning.inzien') ? null : $call->user->id);
            $sheets = $result['sheets'];
            [$fileName, $summary, $truncated] = ['urenstaat-'.$from.'-'.$to, ['van' => $from, 'tot' => $to, 'uren' => $result['hours'], 'urenregels' => $result['hour_lines'], 'materiaalregels' => $result['material_lines']], $result['truncated']];
        } else {
            [$sheet, $fileName, $summary, $truncated] = $kind === 'openstaande_facturen' ? $this->openInvoices($day) : $this->stockList($day);
            $sheets = SensitiveData::sheets([$sheet], self::SENSITIVE_COLUMNS, $call->user);
        }

        $stored = $this->downloads->put($call->user, $fileName, $this->writer->build($sheets));
        if ($stored === null) {
            return ToolResult::error('Het rapport is te groot om klaar te zetten. Kies een kleiner rapport.');
        }
        $this->audit->record('rapport_via_ai', $call->user->id, ['soort' => $kind, 'via' => 'ai-koppeling']);

        return ToolResult::ok([
            'status' => 'klaar', 'soort' => $kind, ...$summary, 'bestand' => $stored['fileName'],
            'downloadLink' => Endpoints::url('/app/ai-rapport/'.$stored['token']),
            'geldigTot' => CarbonImmutable::createFromTimestamp($stored['expiresAt'])->toIso8601ZuluString(),
            ...($truncated ? ['afgekapt' => true, 'waarschuwing' => 'Het rapport bevat hoogstens '.self::MAX_ROWS.' regels per tabblad; er zijn er meer. Zeg dat tegen de gebruiker.'] : []),
            'let_op' => 'Geef de link aan de gebruiker; hij moet in AquaTech ingelogd zijn en de link werkt 15 minuten.',
        ]);
    }

    /**
     * @return array{0: array{name: string, header: list<string>, rows: list<list<scalar|null>>}, 1: string, 2: array<string, mixed>, 3: bool}
     */
    private function openInvoices(string $day): array
    {
        $result = $this->lookups->openInvoiceRows(self::MAX_ROWS);
        $rows = [];
        $total = 0.0;
        foreach ($result['rows'] as $invoice) {
            $amount = is_numeric($invoice['bedragInclBtw'] ?? null) ? (float) $invoice['bedragInclBtw'] : 0.0;
            $open = is_numeric($invoice['openstaand'] ?? null) ? (float) $invoice['openstaand'] : 0.0;
            $total += $open;
            $rows[] = [
                self::scalar($invoice['klant'] ?? ''), self::scalar($invoice['nummer'] ?? ''), self::scalar($invoice['soort'] ?? ''),
                self::scalar($invoice['datum'] ?? null), self::scalar($invoice['vervaldatum'] ?? null), self::scalar($invoice['dagenTeLaat'] ?? 0), $amount, $open,
            ];
        }
        $summary = ['aantalFacturen' => count($rows), 'totaalOpenstaand' => $result['truncated']
            ? $this->lookups->openInvoices(false, 1)['totaalOpenstaand']
            : round($total, 2)];

        return [
            ['name' => 'Openstaand', 'header' => ['Klant', 'Nummer', 'Soort', 'Datum', 'Vervaldatum', 'Dagen te laat', 'Bedrag incl. btw', 'Openstaand incl. btw'], 'rows' => $rows],
            'openstaande-facturen-'.$day, $summary, $result['truncated'],
        ];
    }

    /**
     * @return array{0: array{name: string, header: list<string>, rows: list<list<scalar|null>>}, 1: string, 2: array<string, mixed>, 3: bool}
     */
    private function stockList(string $day): array
    {
        $rows = [];
        $truncated = false;
        foreach ($this->catalogue->all() as $article) {
            $lines = $article['sub_items'] === []
                ? [[$article['code'], $article['name'], $article['price_cents'], $article['available']]]
                : array_map(static fn (array $subItem): array => [$subItem['code'], $subItem['name'], $subItem['price_cents'], $subItem['available']], $article['sub_items']);
            foreach ($lines as [$code, $name, $priceCents, $available]) {
                if (count($rows) >= self::MAX_ROWS) {
                    $truncated = true;
                    break 2;
                }
                $rows[] = [$code, $name, $article['unit'] !== '' ? $article['unit'] : 'st', ToolInput::euros($priceCents), $article['vat_rate'], $available];
            }
        }
        // Articles without a sale price are in stock too: the price cell stays empty.
        foreach ($this->catalogue->unpriced() as $article) {
            if (count($rows) >= self::MAX_ROWS) {
                $truncated = true;
                break;
            }
            $rows[] = [$article['code'], $article['name'], $article['unit'] !== '' ? $article['unit'] : 'st', null, $article['vat_rate'], $article['available']];
        }

        return [
            ['name' => 'Voorraad', 'header' => ['Code', 'Naam', 'Eenheid', 'Prijs excl. btw', 'Btw %', 'Beschikbaar'], 'rows' => $rows],
            'voorraadlijst-'.$day, ['aantalArtikelen' => count($rows)], $truncated,
        ];
    }

    /** A value from a lookup view as spreadsheet cell. */
    private static function scalar(mixed $value): string|int|float|bool|null
    {
        return is_scalar($value) || $value === null ? $value : null;
    }
}
