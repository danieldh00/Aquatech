<?php

namespace App\Domains\WorkOrders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Invoices\Invoice;
use App\Domains\Quotes\QuoteSettings;
use App\Support\Spreadsheet\XlsxWriter;

/**
 * Nacalculatie per work order (ADR 0084): the budget (the accepted quote, else the steps and material of the work
 * order) next to what was booked (hours and material) and what was invoiced, with cost and margin. Port of the old
 * costing core (hub/frontend/werkorders/costing-core.js), in cents and hundredths.
 *
 * "Value" is at the sale price (quote price, else the sale price of the article; labour at the hourly rate of the
 * quote), "cost" is booked hours × the internal cost per hour plus used material × the purchase price. Revenue is what
 * was invoiced definitively (credit notes count negative, deposit invoices of the quote count once there is an invoice
 * of the work order itself); without an invoice the quote counts (net, after discount), and without a quote an estimate
 * from the work order. Purchase prices and the cost per hour never leave this calculation for a customer.
 *
 * @phpstan-import-type CostingQuote from QuoteSource
 *
 * @phpstan-type CostingInvoice array{number: string|null, status: string, excl_cents: int}
 * @phpstan-type CostingArticle array{sale_price_cents: int|null, cost_price_cents: int|null}
 * @phpstan-type CostingInput array{quote: CostingQuote|null, steps_hundredths: int, planned: list<array{code: string, description: string, unit: string, quantity_hundredths: int}>, used: list<array{code: string, description: string, unit: string, quantity_hundredths: int}>, minutes: int, articles: array<string, CostingArticle>, invoices: list<CostingInvoice>, hourly_rate_cents: int, hourly_cost_cents: int}
 * @phpstan-type MaterialRow array{code: string, description: string, unit: string, planned_hundredths: int, used_hundredths: int, diff_hundredths: int, price_cents: int, cost_price_cents: int|null, planned_cents: int, used_cents: int, used_cost_cents: int|null, extra: bool}
 * @phpstan-type Totals array{labour_cents: int, materials_cents: int, other_cents: int, subtotal_cents: int, discount_cents: int, net_cents: int}
 * @phpstan-type Costing array{source: string, labour: array{planned_hundredths: int, actual_hundredths: int, diff_hundredths: int, rate_cents: int, cost_rate_cents: int, planned_cents: int, actual_cents: int, cost_cents: int}, materials: list<MaterialRow>, discount_note: string, has_discount: bool, budget: Totals, actual: Totals, cost: array{labour_cents: int, materials_cents: int, total_cents: int, complete: bool}, invoiced: array{amount_cents: int, count: int, concepts: int, numbers: list<string>}, revenue_cents: int, revenue_source: string, margin_cents: int, margin_bp: int|null, warnings: list<string>}
 */
final class WorkOrderCosting
{
    public function __construct(
        private readonly QuoteSource $quotes,
        private readonly WorkLog $log,
        private readonly ArticleDirectory $articles,
        private readonly QuoteSettings $settings,
        private readonly XlsxWriter $writer,
    ) {}

    /**
     * The costing of one work order, with the quote number when there is one.
     *
     * @return array{quote: array{id: string, number: string}|null, costing: Costing}
     */
    public function of(WorkOrder $workOrder): array
    {
        $quote = $workOrder->quote_id === null ? null : $this->quotes->forCosting($workOrder->quote_id);
        $data = WorkOrderData::clean($workOrder->data);
        $logged = $this->log->forWorkOrder($workOrder->id);
        $used = [];
        foreach ($logged['materials'] as $material) {
            $used[] = ['code' => $material->code, 'description' => $material->description, 'unit' => $material->unit, 'quantity_hundredths' => $material->quantity_hundredths];
        }
        $planned = array_map(static fn (array $material): array => [
            'code' => $material['code'], 'description' => $material['description'], 'unit' => $material['unit'], 'quantity_hundredths' => $material['quantity_hundredths'],
        ], $data['materials']);
        $codes = array_merge(
            array_map(static fn (array $line): string => (string) $line['code'], $quote['lines'] ?? []),
            array_column($planned, 'code'),
            array_column($used, 'code'),
        );
        $settings = $this->settings->get();
        $result = self::calculate([
            'quote' => $quote,
            'steps_hundredths' => (int) round(array_sum(array_map(static fn (array $step): float => $step['hours'], $data['steps'])) * 100),
            'planned' => $planned,
            'used' => $used,
            'minutes' => array_sum(array_map(static fn (WorkOrderHour $hour): int => $hour->minutes, $logged['hours'])),
            'articles' => $this->articlesFor($codes),
            'invoices' => $this->invoices($workOrder),
            'hourly_rate_cents' => $this->settings->hourlyRateIfSet() ?? 0,
            'hourly_cost_cents' => $settings['hourly_cost_cents'],
        ]);

        return ['quote' => $quote === null ? null : ['id' => $quote['id'], 'number' => $quote['number']], 'costing' => $result];
    }

    /**
     * The costing as .xlsx: a summary and the material lines, amounts in euros excl. VAT.
     */
    public function workbook(WorkOrder $workOrder): string
    {
        $found = $this->of($workOrder);
        $costing = $found['costing'];
        $euro = static fn (?int $cents): ?float => $cents === null ? null : $cents / 100;
        $qty = static fn (int $hundredths): float => $hundredths / 100;
        $summary = [
            ['Werkorder', $workOrder->number, null, null],
            ['Offerte', $found['quote']['number'] ?? 'geen', null, null],
            ['Uren', $qty($costing['labour']['planned_hundredths']), $qty($costing['labour']['actual_hundredths']), $qty($costing['labour']['diff_hundredths'])],
            ['Arbeid', $euro($costing['budget']['labour_cents']), $euro($costing['actual']['labour_cents']), $euro($costing['actual']['labour_cents'] - $costing['budget']['labour_cents'])],
            ['Materiaal', $euro($costing['budget']['materials_cents']), $euro($costing['actual']['materials_cents']), $euro($costing['actual']['materials_cents'] - $costing['budget']['materials_cents'])],
            ['Overig', $euro($costing['budget']['other_cents']), $euro($costing['actual']['other_cents']), 0.0],
            ['Korting', $euro(-$costing['budget']['discount_cents']), $euro(-$costing['actual']['discount_cents']), $euro($costing['budget']['discount_cents'] - $costing['actual']['discount_cents'])],
            ['Netto', $euro($costing['budget']['net_cents']), $euro($costing['actual']['net_cents']), $euro($costing['actual']['net_cents'] - $costing['budget']['net_cents'])],
            ['Kosten arbeid', null, $euro($costing['cost']['labour_cents']), null],
            ['Kosten materiaal', null, $euro($costing['cost']['materials_cents']), null],
            ['Kosten totaal', null, $euro($costing['cost']['total_cents']), null],
            ['Opbrengst ('.$costing['revenue_source'].')', null, $euro($costing['revenue_cents']), null],
            ['Marge', null, $euro($costing['margin_cents']), null],
            ['Marge %', null, $costing['margin_bp'] === null ? null : $costing['margin_bp'] / 100, null],
        ];
        foreach ($costing['warnings'] as $warning) {
            $summary[] = ['Let op', $warning, null, null];
        }
        $materials = array_map(static fn (array $row): array => [
            $row['code'], $row['description'], $row['unit'], $qty($row['planned_hundredths']), $qty($row['used_hundredths']), $qty($row['diff_hundredths']),
            $euro($row['price_cents']), $euro($row['cost_price_cents']), $euro($row['planned_cents']), $euro($row['used_cents']), $euro($row['used_cost_cents']),
            $row['extra'] ? 'ja' : '',
        ], $costing['materials']);

        return $this->writer->build([
            ['name' => 'Nacalculatie', 'header' => ['Post', 'Begroot', 'Werkelijk', 'Verschil'], 'rows' => $summary],
            ['name' => 'Materiaal', 'header' => ['Code', 'Omschrijving', 'Eenheid', 'Begroot', 'Verbruikt', 'Verschil', 'Prijs', 'Inkoopprijs', 'Begroot bedrag', 'Verbruikt bedrag', 'Kosten', 'Extra'], 'rows' => $materials],
        ]);
    }

    /**
     * The calculation itself, without database: see the class comment for what each figure means.
     *
     * @param  CostingInput  $input
     * @return Costing
     */
    public static function calculate(array $input): array
    {
        $quote = $input['quote'];
        $articles = $input['articles'];
        $rate = $input['hourly_rate_cents'];
        $costRate = $input['hourly_cost_cents'];
        $warnings = [];
        /** @var list<array{code: string, description: string, unit: string, quantity_hundredths: int, planned: bool, price: int|null, amount: int|null}> $entries */
        $entries = [];
        $plannedHundredths = 0;
        $plannedLabour = 0;
        $plannedHourAmount = 0;
        $plannedOther = 0;
        $discountBp = 0;
        $discountFixed = 0;
        if ($quote !== null) {
            $discountFixed = $quote['discount_type'] === 'amount' ? max(0, $quote['discount_cents']) : 0;
            $discountBp = $discountFixed > 0 ? 0 : max(0, min(10000, $quote['discount_bp']));
            foreach ($quote['lines'] as $line) {
                $amount = $line['amount_cents'];
                if ($line['section'] === 'arbeid') {
                    $plannedLabour += $amount;
                    if (self::isHours($line['unit'])) {
                        $plannedHundredths += $line['quantity_hundredths'];
                        $plannedHourAmount += $amount;
                    }
                } elseif ($line['section'] === 'materiaal' && self::keyOf($line['code'], $line['description']) !== '') {
                    $entries[] = [
                        'code' => (string) $line['code'], 'description' => $line['description'], 'unit' => (string) $line['unit'],
                        'quantity_hundredths' => $line['quantity_hundredths'], 'planned' => true, 'price' => $line['unit_price_cents'], 'amount' => $amount,
                    ];
                } else {
                    $plannedOther += $amount;
                }
            }
        } else {
            $plannedHundredths = $input['steps_hundredths'];
            $plannedLabour = self::times($plannedHundredths, $rate);
            foreach ($input['planned'] as $line) {
                $entries[] = $line + ['planned' => true, 'price' => $articles[mb_strtoupper(trim($line['code']))]['sale_price_cents'] ?? null, 'amount' => null];
            }
        }
        foreach ($input['used'] as $line) {
            $entries[] = $line + ['planned' => false, 'price' => null, 'amount' => null];
        }

        /** @var array<string, array{code: string, description: string, unit: string, planned: int, used: int, price: int|null, planned_cents: int}> $materials */
        $materials = [];
        foreach ($entries as $entry) {
            $key = self::keyOf($entry['code'], $entry['description']);
            if ($key === '') {
                continue;
            }
            $material = $materials[$key] ?? [
                'code' => mb_strtoupper(trim($entry['code'])), 'description' => $entry['description'] !== '' ? $entry['description'] : $entry['code'],
                'unit' => $entry['unit'], 'planned' => 0, 'used' => 0, 'price' => null, 'planned_cents' => 0,
            ];
            if ($entry['planned']) {
                $material['price'] ??= $entry['price'];
                $material['planned'] += $entry['quantity_hundredths'];
                $material['planned_cents'] += $entry['amount'] ?? self::times($entry['quantity_hundredths'], $material['price'] ?? 0);
            } else {
                $material['used'] += $entry['quantity_hundredths'];
            }
            $materials[$key] = $material;
        }
        $actualHundredths = intdiv($input['minutes'] * 100 + 30, 60);

        $missingPrice = [];
        $missingCost = [];
        $rows = [];
        foreach ($materials as $material) {
            $article = $material['code'] !== '' ? $articles[$material['code']] ?? null : null;
            $price = $material['price'];
            if ($price === null) {
                $price = $article['sale_price_cents'] ?? null;
                if ($price === null && ($material['used'] !== 0 || $material['planned'] > 0)) {
                    $missingPrice[] = $material['code'] !== '' ? $material['code'] : $material['description'];
                }
            }
            $costPrice = $article['cost_price_cents'] ?? null;
            if ($costPrice === null && $material['used'] !== 0) {
                $missingCost[] = $material['code'] !== '' ? $material['code'] : $material['description'];
            }
            $rows[] = [
                'code' => $material['code'], 'description' => $material['description'], 'unit' => $material['unit'],
                'planned_hundredths' => $material['planned'], 'used_hundredths' => $material['used'], 'diff_hundredths' => $material['used'] - $material['planned'],
                'price_cents' => $price ?? 0, 'cost_price_cents' => $costPrice,
                'planned_cents' => $material['planned_cents'], 'used_cents' => self::times($material['used'], $price ?? 0),
                'used_cost_cents' => $costPrice === null ? null : self::times($material['used'], $costPrice),
                'extra' => $material['planned'] === 0 && $material['used'] !== 0,
            ];
        }

        $budgetMaterials = array_sum(array_column($rows, 'planned_cents'));
        $actualMaterials = array_sum(array_column($rows, 'used_cents'));
        $budgetSubtotal = $plannedLabour + $budgetMaterials + $plannedOther;
        // Actual labour at the same rate as the budget: the average rate of the hour lines of the quote, else the
        // hourly rate of the settings. Fixed labour items (no hours) are not booked: actual = budget.
        $labourRate = $quote !== null && $plannedHundredths > 0 ? intdiv($plannedHourAmount * 100 + intdiv($plannedHundredths, 2), $plannedHundredths) : $rate;
        $fixedLabour = $quote !== null ? $plannedLabour - $plannedHourAmount : 0;
        $actualLabour = self::times($actualHundredths, $labourRate) + $fixedLabour;
        $actualSubtotal = $actualLabour + $actualMaterials + $plannedOther;
        $discount = static fn (int $subtotal): int => $discountFixed > 0 ? min($discountFixed, max(0, $subtotal)) : (int) round($subtotal * $discountBp / 10000);
        $budget = ['labour_cents' => $plannedLabour, 'materials_cents' => $budgetMaterials, 'other_cents' => $plannedOther, 'subtotal_cents' => $budgetSubtotal, 'discount_cents' => $discount($budgetSubtotal), 'net_cents' => $budgetSubtotal - $discount($budgetSubtotal)];
        $actual = ['labour_cents' => $actualLabour, 'materials_cents' => $actualMaterials, 'other_cents' => $plannedOther, 'subtotal_cents' => $actualSubtotal, 'discount_cents' => $discount($actualSubtotal), 'net_cents' => $actualSubtotal - $discount($actualSubtotal)];

        $labourCost = self::times($actualHundredths, $costRate);
        $materialCost = array_sum(array_map(static fn (array $row): int => $row['used_cost_cents'] ?? 0, $rows));
        $cost = ['labour_cents' => $labourCost, 'materials_cents' => $materialCost, 'total_cents' => $labourCost + $materialCost, 'complete' => ($costRate > 0 || $actualHundredths === 0) && $missingCost === []];

        $final = array_values(array_filter($input['invoices'], static fn (array $invoice): bool => in_array($invoice['status'], [Invoice::FINAL, Invoice::PAID], true)));
        $concepts = count(array_filter($input['invoices'], static fn (array $invoice): bool => $invoice['status'] === Invoice::DRAFT));
        $invoiced = [
            'amount_cents' => array_sum(array_column($final, 'excl_cents')), 'count' => count($final), 'concepts' => $concepts,
            'numbers' => array_values(array_filter(array_column($final, 'number'), static fn (?string $number): bool => $number !== null && $number !== '')),
        ];
        $revenueSource = $final !== [] ? 'factuur' : ($quote !== null ? 'offerte' : 'schatting');
        $revenue = $final !== [] ? $invoiced['amount_cents'] : $budget['net_cents'];
        $margin = $revenue - $cost['total_cents'];

        if ($quote === null) {
            $warnings[] = 'Geen offerte: de begroting komt uit de werkstappen en de materiaallijst van de werkorder.';
        }
        if ($quote === null && $rate === 0 && ($plannedHundredths > 0 || $actualHundredths > 0)) {
            $warnings[] = 'Vul het uurtarief in (Offertes > Instellingen); de arbeid telt nu als € 0.';
        }
        if ($actualHundredths > 0 && $costRate === 0) {
            $warnings[] = 'Vul de kostprijs per uur in (Offertes > Instellingen); de arbeidskosten tellen nu niet mee.';
        }
        if ($missingCost !== []) {
            $warnings[] = 'Geen inkoopprijs voor '.implode(', ', $missingCost).'; die kosten tellen niet mee.';
        }
        if ($missingPrice !== []) {
            $warnings[] = 'Geen verkoopprijs voor '.implode(', ', $missingPrice).'; de waarde telt als € 0.';
        }
        if ($concepts > 0) {
            $warnings[] = $concepts === 1 ? 'Eén conceptfactuur telt nog niet mee.' : $concepts.' conceptfacturen tellen nog niet mee.';
        }

        return [
            'source' => $quote !== null ? 'offerte' : 'werkorder',
            'labour' => [
                'planned_hundredths' => $plannedHundredths, 'actual_hundredths' => $actualHundredths, 'diff_hundredths' => $actualHundredths - $plannedHundredths,
                'rate_cents' => $labourRate, 'cost_rate_cents' => $costRate, 'planned_cents' => $plannedLabour, 'actual_cents' => $actualLabour, 'cost_cents' => $labourCost,
            ],
            'materials' => $rows,
            'discount_note' => $quote['discount_note'] ?? '',
            'has_discount' => $discountBp > 0 || $discountFixed > 0,
            'budget' => $budget,
            'actual' => $actual,
            'cost' => $cost,
            'invoiced' => $invoiced,
            'revenue_cents' => $revenue,
            'revenue_source' => $revenueSource,
            'margin_cents' => $margin,
            'margin_bp' => $revenue > 0 ? (int) round($margin * 10000 / $revenue) : null,
            'warnings' => $warnings,
        ];
    }

    /**
     * The invoices that count for the work order: its own invoices and credit notes, and the deposit invoices of its
     * quote (with their credit notes) once the work order itself has a final invoice; until then the quote counts.
     *
     * @return list<CostingInvoice>
     */
    private function invoices(WorkOrder $workOrder): array
    {
        $own = Invoice::query()->select(['number', 'status', 'excl_cents'])->where('work_order_id', $workOrder->id)->limit(200)->get();
        $rows = [];
        foreach ($own as $invoice) {
            $rows[] = ['number' => $invoice->number, 'status' => $invoice->status, 'excl_cents' => (int) $invoice->excl_cents];
        }
        $hasFinal = array_filter($rows, static fn (array $row): bool => $row['status'] !== Invoice::DRAFT) !== [];
        if ($hasFinal && $workOrder->quote_id !== null) {
            $deposits = Invoice::query()->select(['number', 'status', 'excl_cents'])->where('quote_id', $workOrder->quote_id)
                ->whereNull('work_order_id')->whereNotNull('deposit')->where('status', '<>', Invoice::DRAFT)->limit(50)->get();
            foreach ($deposits as $invoice) {
                $rows[] = ['number' => $invoice->number, 'status' => $invoice->status, 'excl_cents' => (int) $invoice->excl_cents];
            }
        }

        return $rows;
    }

    /**
     * Sale and purchase prices per code in capitals (two queries, whatever the number of codes).
     *
     * @param  list<string>  $codes
     * @return array<string, CostingArticle>
     */
    private function articlesFor(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map(static fn (string $code): string => mb_strtoupper(trim($code)), $codes))));
        if ($codes === []) {
            return [];
        }
        // byCodes finds codes in any capitals and old numbers (aliases); the sale price follows per article id.
        $found = $this->articles->byCodes($codes);
        $ids = array_values(array_unique(array_column($found, 'id')));
        $prices = [];
        foreach ($ids === [] ? [] : $this->articles->orderable($ids) as $article) {
            $prices[$article['id']] = $article['sale_price_cents'];
        }
        $out = [];
        foreach ($found as $code => $article) {
            $out[$code] = ['sale_price_cents' => $prices[$article['id']] ?? null, 'cost_price_cents' => $article['cost_price_cents']];
        }

        return $out;
    }

    /** The key that joins material lines: the code, else the description, in capitals. */
    private static function keyOf(?string $code, string $description): string
    {
        $code = trim((string) $code);

        return mb_strtoupper($code !== '' ? $code : trim($description));
    }

    /** Whether a unit means hours. */
    private static function isHours(?string $unit): bool
    {
        return preg_match('/^(uur|uren|u)$/i', trim((string) $unit)) === 1;
    }

    /** Quantity in hundredths × price in cents, rounded to whole cents. */
    private static function times(int $hundredths, int $cents): int
    {
        return (int) round($hundredths * $cents / 100);
    }
}
