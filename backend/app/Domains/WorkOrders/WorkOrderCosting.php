<?php

namespace App\Domains\WorkOrders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLine;
use App\Domains\Quotes\Installation\InstallationCalculator;
use App\Domains\Quotes\QuoteSettings;
use App\Domains\Stock\Quantity;
use App\Models\User;
use App\Support\Money;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The nacalculatie of a work order (ADR 0170): per line what was planned and what was used, with the cost, next to the
 * revenue. Until the administrator makes it final it is filled from the work order: registered material and hours, else
 * what was planned, plus Meerwerk and other costs; only what he changed is saved. Making it final books the
 * material off (WorkOrderStock::settle) and freezes the lines with the cost prices of that moment; doing so again books
 * only the difference. It never changes an invoice.
 *
 * Revenue is what was invoiced definitively (credit notes count negative, deposit invoices of the quote count once the
 * work order itself has an invoice), and until then what the invoice will be. Next to a sales order of the same quote only the
 * part of the deposit that was deducted here counts: the rest was deducted on the invoice of that order.
 *
 * @phpstan-import-type PlannedJob from InstallationWork
 * @phpstan-import-type CostingQuote from QuoteSource
 *
 * @phpstan-type CostingLine array{key: string, kind: string, origin: string, article_id: string|null, code: string, description: string, unit: string, planned_hundredths: int, actual_hundredths: int, unit_cost_cents: int|null, edited: bool}
 * @phpstan-type CostingLineInput array{key: string, kind: string, article_id?: string|null, description?: string, unit?: string, actual_hundredths: int, unit_cost_cents?: int|null}
 * @phpstan-type CostedLine array{key: string, kind: string, origin: string, article_id: string|null, code: string, description: string, unit: string, planned_hundredths: int, actual_hundredths: int, unit_cost_cents: int|null, edited: bool, cost_cents: int|null}
 * @phpstan-type Costs array{materials_cents: int, labour_cents: int, other_cents: int, total_cents: int}
 * @phpstan-type Costing array{status: string, revision: int, basis: string, finalized_at: string|null, finalized_by: string, blockers: list<string>, lines: list<CostedLine>, planned: Costs, cost: array{materials_cents: int, labour_cents: int, other_cents: int, total_cents: int, complete: bool}, invoiced: array{amount_cents: int, count: int, concepts: int, numbers: list<string>}, revenue_cents: int, revenue_source: key-of<self::REVENUE_LABELS>, margin_cents: int, margin_bp: int|null, warnings: list<string>}
 * @phpstan-type CostingReturn array{article_id: string, code: string, name: string, unit: string, quantity_hundredths: int, corrected: bool}
 */
final class WorkOrderCosting
{
    private const int PER_HUNDREDTH = Quantity::SCALE / 100;

    public const string MATERIAL = 'materiaal';

    public const string HOURS = 'uren';

    public const string OTHER = 'overig';

    public const array KINDS = [self::MATERIAL, self::HOURS, self::OTHER];

    public const array KIND_LABELS = [self::MATERIAL => 'Materiaal', self::HOURS => 'Uren', self::OTHER => 'Overige kosten'];

    /** Where the revenue comes from. */
    public const array REVENUE_LABELS = ['factuur' => 'gefactureerd', 'offerte' => 'volgens offerte', 'bestelling' => 'volgens bestelling', 'schatting' => 'verwacht'];

    /** Key of the line with the hours of the lead installer and everybody without a line of his own. */
    private const string WORK = 'uren';

    /** Key of the line with the travel time. */
    private const string TRAVEL = 't:uren';

    /** Prefix of the key of a line the administrator added. */
    public const string MANUAL = 'm:';

    public function __construct(
        private readonly QuoteSource $quotes,
        private readonly OrderSource $orders,
        private readonly WorkOrderInvoicer $invoicer,
        private readonly WorkOrderBook $book,
        private readonly WorkOrderStock $stock,
        private readonly WorkOrderArticles $lookup,
        private readonly ArticleDirectory $articles,
        private readonly QuoteSettings $settings,
        private readonly XlsxWriter $writer,
    ) {}

    /**
     * @return Costing
     */
    public function of(WorkOrder $workOrder): array
    {
        return $this->forMany([$workOrder])[$workOrder->id];
    }

    /**
     * The nacalculatie of several work orders, with one set of queries for all of them.
     *
     * @param  list<WorkOrder>  $workOrders
     * @return array<string, Costing>
     */
    public function forMany(array $workOrders): array
    {
        $ids = array_map(static fn (WorkOrder $workOrder): string => $workOrder->id, $workOrders);
        $records = WorkOrderCostingRecord::query()->select(WorkOrderCostingRecord::COLUMNS)->whereIn('work_order_id', $ids)->get()->keyBy('work_order_id');
        $extras = WorkOrderExtra::query()->select(WorkOrderExtra::COLUMNS)->whereIn('work_order_id', $ids)->orderBy('created_at')->orderBy('id')->get()->groupBy('work_order_id');
        $quotes = $this->quotesOf($workOrders);
        $lines = $this->live(array_values(array_filter($workOrders, static fn (WorkOrder $workOrder): bool => $records->get($workOrder->id)?->status !== WorkOrderCostingRecord::FINAL)), $extras, $quotes);
        $invoices = $this->invoices($workOrders);
        $expected = $this->expected($workOrders, $extras, $quotes, $invoices);
        $out = [];
        foreach ($workOrders as $workOrder) {
            $record = $records->get($workOrder->id);
            $base = $lines[$workOrder->id] ?? ($record === null ? [] : self::stored($record));
            $found = $record === null || $record->status === WorkOrderCostingRecord::FINAL ? $base : self::withChanges($base, self::stored($record));
            $mine = array_values($extras->get($workOrder->id, new Collection)->all());
            $out[$workOrder->id] = $this->result($workOrder, $record, $base, $found, $mine, $invoices[$workOrder->id] ?? [], $expected[$workOrder->id]);
        }

        return $out;
    }

    /**
     * Saves the changes of the administrator as a concept, or makes the nacalculatie final. `$revision` is the one the
     * screen started from and `$basis` the lines it showed: material or hours registered since then would otherwise count as
     * not used. Null lines: as it stands now (taking everything over).
     *
     * `$returns` is the answer per article to returns(): true puts it back in stock, false leaves the stock as it is.
     *
     * @param  list<CostingLineInput>|null  $lines
     * @param  array<string, bool>  $returns
     *
     * @throws WorkOrderRefused
     */
    public function save(WorkOrder $workOrder, ?array $lines, int $revision, bool $final, User $actor, ?string $basis = null, array $returns = []): void
    {
        DB::transaction(function () use ($workOrder, $lines, $revision, $final, $actor, $basis, $returns): void {
            $locked = $this->book->lock($workOrder->id);
            $record = WorkOrderCostingRecord::query()->select(WorkOrderCostingRecord::COLUMNS)->where('work_order_id', $locked->id)->lockForUpdate()->first();
            if ($revision !== ($record->revision ?? 0)) {
                throw WorkOrderRefused::because('costing_changed', extra: ['revision' => $record->revision ?? 0]);
            }
            $wasFinal = $record?->status === WorkOrderCostingRecord::FINAL;
            if (($final || $wasFinal) && $locked->status !== WorkOrder::DONE) {
                throw WorkOrderRefused::because('costing_not_done');
            }
            if ($wasFinal && ! $final) {
                throw WorkOrderRefused::because('costing_final', 'De nacalculatie is definitief. Een aanpassing maak je meteen definitief.');
            }
            $extras = WorkOrderExtra::query()->select(WorkOrderExtra::COLUMNS)->where('work_order_id', $locked->id)->orderBy('created_at')->orderBy('id')->get();
            if ($final && $extras->whereIn('status', WorkOrderExtra::OPEN)->isNotEmpty()) {
                throw WorkOrderRefused::because('extra_open');
            }
            $stored = $record === null ? [] : self::stored($record);
            $base = $wasFinal ? $stored : $this->live([$locked], $extras->groupBy('work_order_id'), $this->quotesOf([$locked]))[$locked->id];
            self::refuseOtherBasis($base, $basis);
            $now = $lines === null ? ($wasFinal ? $base : self::withChanges($base, $stored)) : $this->changed($base, $lines);
            $record ??= (new WorkOrderCostingRecord)->forceFill(['work_order_id' => $locked->id, 'revision' => 0]);
            $record->revision++;
            $record->lines = $final ? $now : self::onlyChanges($base, $now);
            if ($final) {
                $open = $wasFinal ? [] : array_filter($this->returnsOf($locked, $now), static fn (array $return): bool => ! isset($returns[$return['article_id']]));
                if ($open !== []) {
                    throw WorkOrderRefused::because('costing_returns', 'Er komt materiaal terug op de voorraad: '.implode(', ', array_map(
                        static fn (array $return): string => $return['code'].' '.Quantity::format($return['quantity_hundredths'] * self::PER_HUNDREDTH).' '.$return['unit'], $open)).'. Kies per artikel of dat moet.');
                }
                $this->stock->settle($locked, self::perArticle($now), $actor, array_keys(array_filter($returns, static fn (bool $back): bool => ! $back)));
                $record->forceFill(['status' => WorkOrderCostingRecord::FINAL, 'finalized_at' => CarbonImmutable::now(), 'finalized_by' => $actor->id, 'finalized_by_name' => mb_substr($actor->name, 0, 200)]);
            }
            $record->save();
            $this->stock->sync($locked);
        });
    }

    /**
     * What making it final now would put back in stock because the work order booked too much off before (WorkOrderStock::returns).
     * Empty once it is final: from then on a lower quantity is a correction the administrator makes on purpose.
     *
     * @param  Costing  $costing
     * @return list<CostingReturn>
     */
    public function returns(WorkOrder $workOrder, array $costing): array
    {
        return $costing['status'] === WorkOrderCostingRecord::FINAL ? [] : $this->returnsOf($workOrder, $costing['lines']);
    }

    /**
     * @param  list<CostingLine>|list<CostedLine>  $lines
     * @return list<CostingReturn>
     */
    private function returnsOf(WorkOrder $workOrder, array $lines): array
    {
        $returns = $this->stock->returns($workOrder, self::perArticle($lines));
        $articles = $this->articles->byIds(array_map(strval(...), array_keys($returns)));
        $out = [];
        foreach ($returns as $articleId => $return) {
            $article = $articles[$articleId] ?? null;
            $out[] = ['article_id' => $articleId, 'code' => $article['code'] ?? '', 'name' => $article['name'] ?? 'Onbekend artikel', 'unit' => $article['unit'] ?? '',
                'quantity_hundredths' => intdiv($return['quantity'], self::PER_HUNDREDTH), 'corrected' => $return['corrected']];
        }

        return $out;
    }

    /**
     * The nacalculatie as it would be with these lines, without saving: the screen shows the figures while typing.
     *
     * @param  list<CostingLineInput>  $lines
     * @return Costing
     *
     * @throws WorkOrderRefused
     */
    public function preview(WorkOrder $workOrder, array $lines, ?string $basis = null): array
    {
        $record = WorkOrderCostingRecord::query()->select(WorkOrderCostingRecord::COLUMNS)->where('work_order_id', $workOrder->id)->first();
        $extras = WorkOrderExtra::query()->select(WorkOrderExtra::COLUMNS)->where('work_order_id', $workOrder->id)->orderBy('created_at')->orderBy('id')->get();
        $byWorkOrder = $extras->groupBy('work_order_id');
        $quotes = $this->quotesOf([$workOrder]);
        $base = $record?->status === WorkOrderCostingRecord::FINAL ? self::stored($record) : $this->live([$workOrder], $byWorkOrder, $quotes)[$workOrder->id];
        self::refuseOtherBasis($base, $basis);

        $invoices = $this->invoices([$workOrder]);

        return $this->result($workOrder, $record, $base, $this->changed($base, $lines), array_values($extras->all()), $invoices[$workOrder->id] ?? [], $this->expected([$workOrder], $byWorkOrder, $quotes, $invoices)[$workOrder->id]);
    }

    /**
     * @param  list<WorkOrder>  $workOrders
     * @return array<string, CostingQuote>
     */
    private function quotesOf(array $workOrders): array
    {
        return $this->quotes->forCosting(array_values(array_unique(array_filter(array_map(static fn (WorkOrder $workOrder): ?string => $workOrder->quote_id, $workOrders)))));
    }

    /**
     * The nacalculatie as .xlsx: the result and the lines.
     */
    public function workbook(WorkOrder $workOrder): string
    {
        $costing = $this->of($workOrder);
        $euro = static fn (?int $cents): ?float => $cents === null ? null : $cents / 100;
        $pair = static fn (string $label, int $planned, int $actual): array => [$label, $planned / 100, $actual / 100, ($actual - $planned) / 100];
        $planned = $costing['planned'];
        $cost = $costing['cost'];
        $summary = [
            ['Werkorder', $workOrder->number, null, null],
            ['Herkomst', $workOrder->quote_number ?? $workOrder->web_order_number ?? 'geen', null, null],
            ['Status', $costing['status'] === WorkOrderCostingRecord::FINAL ? 'Definitief' : 'Concept', null, null],
            $pair('Kosten materiaal', $planned['materials_cents'], $cost['materials_cents']), $pair('Kosten uren', $planned['labour_cents'], $cost['labour_cents']),
            $pair('Overige kosten', $planned['other_cents'], $cost['other_cents']), $pair('Kosten totaal', $planned['total_cents'], $cost['total_cents']),
            ['Opbrengst ('.self::REVENUE_LABELS[$costing['revenue_source']].')', null, $euro($costing['revenue_cents']), null],
            ['Marge', null, $euro($costing['margin_cents']), null],
            ['Marge %', null, $costing['margin_bp'] === null ? null : $costing['margin_bp'] / 100, null],
        ];
        foreach ($costing['warnings'] as $warning) {
            $summary[] = ['Let op', $warning, null, null];
        }
        $lines = array_map(static fn (array $line): array => [
            self::KIND_LABELS[$line['kind']] ?? $line['kind'], $line['code'], $line['description'], $line['unit'], $line['planned_hundredths'] / 100, $line['actual_hundredths'] / 100,
            ($line['actual_hundredths'] - $line['planned_hundredths']) / 100, $euro($line['unit_cost_cents']), $euro($line['cost_cents']), $line['origin'] === 'meerwerk' ? 'ja' : '',
        ], $costing['lines']);

        return $this->writer->build([
            ['name' => 'Nacalculatie', 'header' => ['Post', 'Gepland', 'Werkelijk', 'Verschil'], 'rows' => $summary],
            ['name' => 'Regels', 'header' => ['Soort', 'Code', 'Omschrijving', 'Eenheid', 'Gepland', 'Werkelijk', 'Verschil', 'Kostprijs', 'Kosten', 'Meerwerk'], 'rows' => $lines],
        ]);
    }

    /**
     * The lines as the work orders have them now, without the changes of the administrator.
     *
     * @param  list<WorkOrder>  $workOrders
     * @param  Collection<array-key, \Illuminate\Database\Eloquent\Collection<int, WorkOrderExtra>>|Collection<array-key, Collection<int, WorkOrderExtra>>  $extras
     * @param  array<string, CostingQuote>  $quotes
     * @return array<string, list<CostingLine>>
     */
    private function live(array $workOrders, Collection $extras, array $quotes): array
    {
        if ($workOrders === []) {
            return [];
        }
        $ids = array_map(static fn (WorkOrder $workOrder): string => $workOrder->id, $workOrders);
        /** @var array<string, list<array{name: string, travel: bool, minutes: int}>> $minutes */
        $minutes = [];
        foreach (WorkOrderHour::query()->whereIn('work_order_id', $ids)->groupBy('work_order_id', 'user_name', 'kind')->selectRaw('work_order_id, user_name, kind, sum(minutes) as minutes')->get() as $row) {
            $sum = $row->getAttribute('minutes');
            $minutes[$row->work_order_id][] = ['name' => $row->user_name, 'travel' => $row->kind === 'reistijd', 'minutes' => is_numeric($sum) ? (int) $sum : 0];
        }
        // Every material line of every work order first, so their articles are looked up in one go.
        $materials = [];
        foreach ($workOrders as $workOrder) {
            foreach (WorkOrderData::clean($workOrder->data)['materials'] as $line) {
                if ($line['quantity_hundredths'] > 0) {
                    $materials[] = ['work_order_id' => $workOrder->id, 'planned' => $line['quantity_hundredths'], 'used' => null, 'extra' => null, 'article_id' => $line['article_id'], 'code' => $line['code'], 'description' => $line['description'], 'unit' => $line['unit']];
                }
            }
        }
        foreach (WorkOrderMaterial::query()->select(['work_order_id', 'article_id', 'code', 'description', 'unit', 'quantity_hundredths'])->whereIn('work_order_id', $ids)->orderBy('created_at')->orderBy('id')->get() as $line) {
            $materials[] = ['work_order_id' => $line->work_order_id, 'planned' => 0, 'used' => $line->quantity_hundredths, 'extra' => null, 'article_id' => $line->article_id, 'code' => $line->code, 'description' => $line->description, 'unit' => $line->unit];
        }
        foreach ($workOrders as $workOrder) {
            foreach ($extras->get($workOrder->id, new Collection) as $extra) {
                if ($extra->kind === WorkOrderExtra::ARTICLE) {
                    $materials[] = ['work_order_id' => $workOrder->id, 'planned' => 0, 'used' => $extra->quantity_hundredths, 'extra' => $extra->id, 'article_id' => $extra->article_id, 'code' => $extra->code, 'description' => $extra->description, 'unit' => $extra->unit];
                }
            }
        }
        $articles = $this->lookup->of($materials);
        $hourCost = $this->hourCost();

        /** @var array<string, array<string, CostingLine>> $out */
        $out = array_fill_keys($ids, []);
        /** @var array<string, array<string, int>> $registered what is registered per line, returns subtracted */
        $registered = [];
        foreach ($materials as $index => $line) {
            $article = $articles[$index] ?? null;
            if ($article !== null && $article['is_group']) {
                $article = null;
            }
            $key = match (true) {
                $line['extra'] !== null => 'x:'.$line['extra'],
                $article !== null => 'a:'.$article['id'],
                default => 't:'.mb_strtoupper(trim($line['code']) !== '' ? trim($line['code']) : trim($line['description'])),
            };
            $row = $out[$line['work_order_id']][$key] ?? [
                'key' => $key, 'kind' => self::MATERIAL, 'origin' => $line['extra'] !== null ? 'meerwerk' : ($line['used'] === null ? 'opdracht' : 'registratie'),
                'article_id' => $article['id'] ?? null, 'code' => $article['code'] ?? $line['code'],
                'description' => $line['description'] !== '' ? $line['description'] : $line['code'], 'unit' => $line['unit'],
                'planned_hundredths' => 0, 'actual_hundredths' => 0, 'unit_cost_cents' => $article['cost_price_cents'] ?? null, 'edited' => false,
            ];
            $row['planned_hundredths'] += $line['planned'];
            if ($line['used'] === null) {
                $row['actual_hundredths'] += $line['planned'];
            } else {
                $registered[$line['work_order_id']][$key] = ($registered[$line['work_order_id']][$key] ?? 0) + $line['used'];
            }
            $out[$line['work_order_id']][$key] = $row;
        }
        foreach ($registered as $id => $sums) {
            foreach ($sums as $key => $sum) {
                // What is registered replaces the planned quantity; with only returns the planned quantity was used, minus those.
                $row = $out[$id][$key] ?? null;
                if ($row !== null) {
                    $out[$id][$key] = [...$row, 'actual_hundredths' => $sum < 0 ? max(0, $row['planned_hundredths'] + $sum) : $sum];
                }
            }
        }
        // What a sales order next to the work order delivers has its cost and its revenue there; only what goes beyond it counts here.
        foreach ($this->orders->delivered($workOrders) as $id => $articleIds) {
            foreach ($articleIds as $articleId => $hundredths) {
                $key = 'a:'.$articleId;
                $row = $out[$id][$key] ?? null;
                if ($row === null || ($registered[$id][$key] ?? -1) < 0) {
                    continue;
                }
                $row['actual_hundredths'] = max(0, $row['actual_hundredths'] - $hundredths);
                $out[$id][$key] = $row;
                if ($row['actual_hundredths'] === 0 && $row['planned_hundredths'] === 0) {
                    unset($out[$id][$key]);
                }
            }
        }
        $line = static fn (string $key, string $kind, string $origin, string $description, string $unit, int $planned, int $actual, ?int $cost): array => [
            'key' => $key, 'kind' => $kind, 'origin' => $origin, 'article_id' => null, 'code' => '', 'description' => $description, 'unit' => $unit,
            'planned_hundredths' => $planned, 'actual_hundredths' => $actual, 'unit_cost_cents' => $cost, 'edited' => false,
        ];
        foreach ($workOrders as $workOrder) {
            $data = WorkOrderData::clean($workOrder->data);
            $rows = array_map(static fn (array $row): array => [...$row, 'actual_hundredths' => max(0, $row['actual_hundredths'])], array_values($out[$workOrder->id]));
            $job = InstallationWork::planned($data, $workOrder->days);
            // Without booked hours the 'Werkelijke uren' of the steps are the actual ones, as on the invoice.
            $steps = array_map(static fn (array $step): array => [...$step, 'hours' => $step['actual_hours'] ?? $step['hours']], $data['steps']);
            $worked = InstallationWork::planned([...$data, 'steps' => $steps], $workOrder->days);
            // Booked minutes per line.
            $booked = [];
            foreach ($minutes[$workOrder->id] ?? [] as $entry) {
                $key = self::hoursKey($job, $entry['name'], $entry['travel']);
                $booked[$key] = ($booked[$key] ?? 0) + $entry['minutes'];
            }
            // Meerwerk hours are part of the booked day and have a line of their own: they come off the booked hours, never off travel.
            $extraMinutes = intdiv(WorkOrderExtra::hours($extras->get($workOrder->id, new Collection)) * 60, 100);
            uksort($booked, static fn (string $left, string $right): int => ($left !== self::WORK) <=> ($right !== self::WORK));
            foreach ($booked as $key => $sum) {
                $off = $key === self::TRAVEL ? 0 : min($sum, $extraMinutes);
                $booked[$key] = $sum - $off;
                $extraMinutes -= $off;
            }
            $hours = static function (string $key, string $description, int $planned, ?int $cost, ?int $unbooked = null) use (&$rows, $booked, $line): void {
                // Once somebody booked hours, a planned line without bookings was not worked: those hours are on the line of
                // somebody else (another account name, or travel booked as work). result() warns about it.
                $actual = isset($booked[$key]) ? intdiv($booked[$key] * 100 + 30, 60) : ($booked === [] ? null : 0);
                if ($planned > 0 || isset($booked[$key])) {
                    $rows[] = $line($key, self::HOURS, isset($booked[$key]) ? 'registratie' : 'opdracht', $description, 'uur', $planned, $actual ?? $unbooked ?? $planned, $cost);
                }
            };
            $total = static fn (array $steps): int => (int) round(array_sum(array_column($steps, 'hours')) * 100);
            $hours(self::WORK, 'Uren', $job['lead_hundredths'] ?? $total($data['steps']), $hourCost, $worked['lead_hundredths'] ?? $total($steps));
            if ($job !== null) {
                $hours(self::TRAVEL, 'Reistijd', $job['travel_hundredths'], $hourCost);
                foreach ($job['helpers'] as $helper) {
                    $hours('h:'.$helper['id'], 'Uren '.$helper['name'], $helper['hundredths'], $helper['cost_rate_cents']);
                }
                if ($job['km_hundredths'] > 0) {
                    $rows[] = $line('t:km', self::OTHER, 'opdracht', 'Reiskosten kilometers', 'km', $job['km_hundredths'], $job['km_hundredths'], $job['km_rate_cents']);
                }
                foreach ($job['companies'] as $company) {
                    $rows[] = $line('c:'.$company['id'], self::OTHER, 'opdracht', 'Ingehuurd: '.$company['name'], '', 100, 100, $company['hired_cents']);
                }
            }
            foreach ($extras->get($workOrder->id, new Collection) as $extra) {
                if ($extra->kind === WorkOrderExtra::HOURS) {
                    $rows[] = $line('x:'.$extra->id, self::HOURS, 'meerwerk', $extra->description, 'uur', 0, $extra->quantity_hundredths, $hourCost);
                }
            }
            foreach ($data['other_costs'] as $cost) {
                if ($cost['description'] !== '') {
                    $rows[] = $line('o:'.$cost['id'], self::OTHER, 'opdracht', $cost['description'], '', $cost['quantity_hundredths'], $cost['quantity_hundredths'], $cost['unit_price_cents']);
                }
            }
            foreach ($quotes[$workOrder->quote_id ?? '']['lines'] ?? [] as $index => $quoted) {
                // The cost of a post is in its material, hours and other costs; that of travel in the kilometres and travel time.
                // A line below zero is a discount to the customer: it lowers the revenue and costs nothing.
                if ($quoted['quantity_hundredths'] >= 0 && $quoted['unit_price_cents'] >= 0 && ! in_array($quoted['section'], ['arbeid', 'materiaal', 'post'], true) && $quoted['key'] !== InstallationCalculator::TRAVEL_KEY) {
                    $rows[] = $line('q:'.$index, self::OTHER, 'opdracht', $quoted['description'], (string) $quoted['unit'], $quoted['quantity_hundredths'], $quoted['quantity_hundredths'], $quoted['unit_price_cents']);
                }
            }
            $out[$workOrder->id] = $rows;
        }

        return array_map(array_values(...), $out);
    }

    /**
     * The lines after the input of the screen: the quantity of every line, an article for a line without one, a cost where the
     * system has none of its own, and added lines. A line that is not in the input was removed: it was not used.
     *
     * @param  list<CostingLine>  $base
     * @param  list<CostingLineInput>  $input
     * @return list<CostingLine>
     *
     * @throws WorkOrderRefused
     */
    private function changed(array $base, array $input): array
    {
        $given = array_column($input, null, 'key');
        $articles = $this->articles->byIds(array_values(array_unique(array_filter(array_map(static fn (array $line): ?string => $line['article_id'] ?? null, $input)))));
        $lines = [];
        foreach ($base as $line) {
            $new = $given[$line['key']] ?? null;
            unset($given[$line['key']]);
            $lines[] = $new === null
                ? [...$line, 'actual_hundredths' => 0, 'edited' => true]
                : self::edited($line, $new, $articles);
        }
        foreach ($given as $key => $new) {
            if (! str_starts_with((string) $key, self::MANUAL)) {
                // The registration behind this line was removed in the meantime.
                throw WorkOrderRefused::because('costing_changed');
            }
            $added = self::edited([
                'key' => (string) $key, 'kind' => $new['kind'], 'origin' => 'handmatig', 'article_id' => null, 'code' => '', 'description' => $new['description'] ?? '', 'unit' => $new['unit'] ?? '',
                'planned_hundredths' => 0, 'actual_hundredths' => 0, 'unit_cost_cents' => $new['kind'] === self::HOURS ? $this->hourCost() : null, 'edited' => true,
            ], $new, $articles);
            $lines[] = $added['description'] !== '' ? $added : throw new WorkOrderRefused('costing_text', 422, 'Vul bij elke toegevoegde regel een omschrijving in.');
        }

        return $lines;
    }

    /**
     * @param  CostingLine  $line
     * @param  CostingLineInput  $new
     * @param  array<string, array{id: string, code: string, name: string, unit: string, is_group: bool, archived: bool, cost_price_cents: int|null}&array<string, mixed>>  $articles
     * @return CostingLine
     *
     * @throws WorkOrderRefused
     */
    private static function edited(array $line, array $new, array $articles): array
    {
        $before = $line;
        $line['actual_hundredths'] = $new['actual_hundredths'];
        $articleId = $new['article_id'] ?? null;
        if ($line['kind'] === self::MATERIAL && $line['article_id'] === null && $articleId !== null) {
            $article = $articles[$articleId] ?? null;
            if ($article === null || $article['is_group'] || $article['archived']) {
                throw WorkOrderRefused::because('costing_article');
            }
            $line = [...$line, 'article_id' => $article['id'], 'code' => $article['code'], 'description' => $line['description'] !== '' ? $line['description'] : $article['name'],
                'unit' => $line['unit'] !== '' ? $line['unit'] : $article['unit'], 'unit_cost_cents' => $article['cost_price_cents']];
        } elseif (array_key_exists('unit_cost_cents', $new) && ($line['kind'] === self::OTHER || ($line['kind'] === self::MATERIAL && $line['article_id'] === null))) {
            $line['unit_cost_cents'] = $new['unit_cost_cents'];
        }
        $line['edited'] = $line['edited'] || $line !== $before;

        return $line;
    }

    /**
     * The saved changes laid over the live lines. A change whose line is gone (its registration was removed) lapses.
     *
     * @param  list<CostingLine>  $live
     * @param  list<CostingLine>  $changes
     * @return list<CostingLine>
     */
    private static function withChanges(array $live, array $changes): array
    {
        $byKey = array_column($changes, null, 'key');
        $lines = [];
        foreach ($live as $line) {
            $change = $byKey[$line['key']] ?? null;
            // What was planned stays that of the work order, the rest is as the administrator left it.
            $lines[] = $change === null ? $line : [...$change, 'planned_hundredths' => $line['planned_hundredths']];
        }

        return [...$lines, ...array_values(array_filter($changes, static fn (array $line): bool => str_starts_with($line['key'], self::MANUAL)))];
    }

    /**
     * What a concept keeps: the lines that differ from the live ones, and the added ones.
     *
     * @param  list<CostingLine>  $live
     * @param  list<CostingLine>  $lines
     * @return list<CostingLine>
     */
    private static function onlyChanges(array $live, array $lines): array
    {
        $byKey = array_column($live, null, 'key');

        return array_values(array_filter($lines, static fn (array $line): bool => ! isset($byKey[$line['key']]) || $line !== $byKey[$line['key']]));
    }

    /**
     * @param  list<CostingLine>|list<CostedLine>  $lines
     * @return array<string, int>
     */
    private static function perArticle(array $lines): array
    {
        $actual = [];
        foreach ($lines as $line) {
            if ($line['kind'] === self::MATERIAL && $line['article_id'] !== null) {
                $actual[$line['article_id']] = ($actual[$line['article_id']] ?? 0) + $line['actual_hundredths'] * self::PER_HUNDREDTH;
            }
        }

        return $actual;
    }

    /**
     * The saved lines in their full shape.
     *
     * @return list<CostingLine>
     */
    private static function stored(WorkOrderCostingRecord $record): array
    {
        $text = static fn (mixed $value): string => is_string($value) ? $value : '';
        $int = static fn (mixed $value): int => is_int($value) ? $value : 0;

        return array_map(static fn (array $line): array => [
            'key' => $text($line['key'] ?? null), 'kind' => $text($line['kind'] ?? null), 'origin' => $text($line['origin'] ?? null),
            'article_id' => is_string($line['article_id'] ?? null) ? $line['article_id'] : null, 'code' => $text($line['code'] ?? null),
            'description' => $text($line['description'] ?? null), 'unit' => $text($line['unit'] ?? null),
            'planned_hundredths' => $int($line['planned_hundredths'] ?? null), 'actual_hundredths' => $int($line['actual_hundredths'] ?? null),
            'unit_cost_cents' => is_int($line['unit_cost_cents'] ?? null) ? $line['unit_cost_cents'] : null, 'edited' => ($line['edited'] ?? false) === true,
        ], $record->lines);
    }

    /**
     * What the lines were filled from: changes as soon as a planned or registered quantity does.
     *
     * @param  list<CostingLine>  $base
     */
    private static function basis(array $base): string
    {
        $parts = array_map(static fn (array $line): array => [$line['key'], $line['planned_hundredths'], $line['actual_hundredths']], $base);

        return hash('xxh128', json_encode($parts, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * @param  list<CostingLine>  $base
     *
     * @throws WorkOrderRefused
     */
    private static function refuseOtherBasis(array $base, ?string $basis): void
    {
        if ($basis !== null && $basis !== self::basis($base)) {
            throw WorkOrderRefused::because('costing_changed');
        }
    }

    /**
     * @param  list<CostingLine>  $base
     * @param  list<CostingLine>  $lines
     * @param  list<WorkOrderExtra>  $extras
     * @param  list<array{number: string|null, status: string, excl_cents: int}>  $invoices
     * @param  int  $expected  the revenue while nothing is invoiced definitively
     * @return Costing
     */
    private function result(WorkOrder $workOrder, ?WorkOrderCostingRecord $record, array $base, array $lines, array $extras, array $invoices, int $expected): array
    {
        $final = $record?->status === WorkOrderCostingRecord::FINAL;
        $planned = self::costs($lines, 'planned_hundredths');
        $cost = self::costs($lines, 'actual_hundredths');
        $missing = array_values(array_filter($lines, static fn (array $line): bool => $line['actual_hundredths'] !== 0 && $line['kind'] !== self::HOURS && $line['unit_cost_cents'] === null));
        $noRate = array_filter($lines, static fn (array $line): bool => $line['kind'] === self::HOURS && $line['actual_hundredths'] !== 0 && ($line['unit_cost_cents'] ?? 0) === 0) !== [];
        $billed = array_values(array_filter($invoices, static fn (array $invoice): bool => in_array($invoice['status'], [Invoice::FINAL, Invoice::PAID], true)));
        $concepts = count(array_filter($invoices, static fn (array $invoice): bool => $invoice['status'] === Invoice::DRAFT));
        $invoiced = [
            'amount_cents' => array_sum(array_column($billed, 'excl_cents')), 'count' => count($billed), 'concepts' => $concepts,
            'numbers' => array_values(array_filter(array_column($billed, 'number'), static fn (?string $number): bool => $number !== null && $number !== '')),
        ];
        $revenue = $billed !== [] ? $invoiced['amount_cents'] : $expected;
        $source = match (true) {
            $billed !== [] => 'factuur',
            $workOrder->quote_id !== null => 'offerte',
            $workOrder->order_material => 'bestelling',
            default => 'schatting',
        };
        $margin = $revenue - $cost['total_cents'];

        $warnings = [];
        if ($noRate) {
            $warnings[] = 'Vul de kostprijs per uur in (Offertes > Instellingen); de arbeidskosten tellen nu niet mee.';
        }
        if ($missing !== []) {
            $warnings[] = 'Geen kostprijs voor '.implode(', ', array_map(static fn (array $line): string => $line['code'] !== '' ? $line['code'] : $line['description'], $missing)).'; die kosten tellen niet mee.';
        }
        $notBooked = array_filter($lines, static fn (array $line): bool => $line['kind'] === self::HOURS && $line['origin'] === 'opdracht' && ! $line['edited'] && $line['planned_hundredths'] > 0 && $line['actual_hundredths'] === 0);
        if ($notBooked !== []) {
            $warnings[] = 'Niet apart geboekt, dus niet meegeteld: '.implode(', ', array_map(static fn (array $line): string => $line['description'].' ('.Quantity::format($line['planned_hundredths'] * self::PER_HUNDREDTH).' uur gepland)', $notBooked)).'. Pas het aantal aan als die uren nog niet bij Uren staan.';
        }
        $loose = array_filter($lines, static fn (array $line): bool => $line['kind'] === self::MATERIAL && $line['article_id'] === null && $line['actual_hundredths'] !== 0);
        if ($loose !== []) {
            $warnings[] = 'Materiaal zonder artikel wordt niet van de voorraad afgeboekt. Kies een artikel als dat wel moet.';
        }
        if ($workOrder->web_order_id !== null && ! $workOrder->order_material) {
            $warnings[] = 'Bestelling '.$workOrder->web_order_number.' levert en factureert haar eigen artikelen; hier telt alleen wat daar bovenop komt.';
        }
        if ($concepts > 0) {
            $warnings[] = $concepts === 1 ? 'Eén conceptfactuur telt nog niet mee.' : $concepts.' conceptfacturen tellen nog niet mee.';
        }
        $blockers = [];
        if ($workOrder->status !== WorkOrder::DONE) {
            $blockers[] = 'Zet de werkorder eerst op Gereed.';
        }
        if (array_filter($extras, static fn (WorkOrderExtra $extra): bool => in_array($extra->status, WorkOrderExtra::OPEN, true)) !== []) {
            $blockers[] = 'Er is nog meerwerk waar niet over beslist is.';
        }

        return [
            'status' => $final ? WorkOrderCostingRecord::FINAL : WorkOrderCostingRecord::CONCEPT,
            'revision' => $record->revision ?? 0,
            'basis' => self::basis($base),
            'finalized_at' => $record?->finalized_at?->toIso8601String(),
            'finalized_by' => $record->finalized_by_name ?? '',
            'blockers' => $blockers,
            'lines' => array_map(static fn (array $line): array => [...$line, 'cost_cents' => $line['unit_cost_cents'] === null ? null : self::times($line['actual_hundredths'], $line['unit_cost_cents'])], $lines),
            'planned' => $planned,
            'cost' => [...$cost, 'complete' => $missing === [] && ! $noRate],
            'invoiced' => $invoiced,
            'revenue_cents' => $revenue,
            'revenue_source' => $source,
            'margin_cents' => $margin,
            'margin_bp' => $revenue > 0 ? (int) round($margin * 10000 / $revenue) : null,
            'warnings' => $warnings,
        ];
    }

    /**
     * The revenue per work order before anything is invoiced definitively: the draft invoices when there are any, else what the
     * invoice will be; with every approved Meerwerk line.
     *
     * @param  list<WorkOrder>  $workOrders
     * @param  Collection<array-key, \Illuminate\Database\Eloquent\Collection<int, WorkOrderExtra>>|Collection<array-key, Collection<int, WorkOrderExtra>>  $extras
     * @param  array<string, CostingQuote>  $quotes
     * @param  array<string, list<array{number: string|null, status: string, excl_cents: int}>>  $invoices
     * @return array<string, int>
     */
    private function expected(array $workOrders, Collection $extras, array $quotes, array $invoices): array
    {
        $approved = [];
        $open = [];
        $out = [];
        foreach ($workOrders as $workOrder) {
            $approved[$workOrder->id] = array_values(array_filter($extras->get($workOrder->id, new Collection)->all(), static fn (WorkOrderExtra $extra): bool => $extra->status === WorkOrderExtra::APPROVED));
            if (($invoices[$workOrder->id] ?? []) === []) {
                $open[] = $workOrder;
            } else {
                $out[$workOrder->id] = array_sum(array_column($invoices[$workOrder->id], 'excl_cents'))
                    + self::extrasCents(array_filter($approved[$workOrder->id], static fn (WorkOrderExtra $extra): bool => $extra->invoice_id === null));
            }
        }

        return $out + $this->invoicer->expectedCents($open, $approved, $quotes);
    }

    /**
     * @param  list<CostingLine>  $lines
     * @param  'planned_hundredths'|'actual_hundredths'  $field
     * @return Costs
     */
    private static function costs(array $lines, string $field): array
    {
        $sum = [self::MATERIAL => 0, self::HOURS => 0, self::OTHER => 0];
        foreach ($lines as $line) {
            if (isset($sum[$line['kind']])) {
                $sum[$line['kind']] += self::times($line[$field], $line['unit_cost_cents'] ?? 0);
            }
        }

        return ['materials_cents' => $sum[self::MATERIAL], 'labour_cents' => $sum[self::HOURS], 'other_cents' => $sum[self::OTHER], 'total_cents' => array_sum($sum)];
    }

    /**
     * Per work order the invoices that count: its own invoices and credit notes, those made on its quote, and the deposit
     * invoices of that quote (with their credit notes) once there is a final invoice.
     *
     * @param  list<WorkOrder>  $workOrders
     * @return array<string, list<array{number: string|null, status: string, excl_cents: int}>>
     */
    private function invoices(array $workOrders): array
    {
        $byQuote = [];
        foreach ($workOrders as $workOrder) {
            if ($workOrder->quote_id !== null) {
                $byQuote[$workOrder->quote_id] = $workOrder->id;
            }
        }
        $columns = ['id', 'number', 'status', 'excl_cents', 'prices_incl', 'vat_reverse_charge', 'work_order_id', 'quote_id', 'deposit', 'credit_of_id'];
        $ids = array_flip(array_map(static fn (WorkOrder $workOrder): string => $workOrder->id, $workOrders));
        $own = Invoice::query()->select($columns)->whereIn('work_order_id', array_keys($ids))->orderBy('created_at')->get();
        // An invoice made on an earlier work order of the quote, cancelled or deleted since, still bills the quote (WorkOrderInvoicer::main).
        $ofQuote = Invoice::query()->select($columns)->whereIn('quote_id', array_keys($byQuote))->whereNotIn('id', $own->modelKeys())
            ->where(static fn (Builder $query): Builder => $query->whereNull('work_order_id')->orWhereNotIn('work_order_id', WorkOrder::live()->whereNotNull('quote_id')->select('id')))
            ->orderBy('created_at')->get();
        $deducted = self::deducted($own->concat($ofQuote));
        $ordered = array_flip($this->orders->quotesWithOrder(array_keys($byQuote)));
        $quoteOf = array_flip($byQuote);
        $rows = [];
        $billed = [];
        $deposits = [];
        // A credit note does not say itself that it takes back a deposit.
        $depositIds = $own->concat($ofQuote)->whereNotNull('deposit')->keyBy('id');
        foreach ($own->concat($ofQuote) as $invoice) {
            $id = isset($ids[(string) $invoice->work_order_id]) ? (string) $invoice->work_order_id : $byQuote[(string) $invoice->quote_id];
            $draft = $invoice->status === Invoice::DRAFT;
            $row = ['number' => $invoice->number, 'status' => $invoice->status, 'excl_cents' => (int) $invoice->excl_cents];
            if ($invoice->deposit !== null || $depositIds->has((string) $invoice->credit_of_id)) {
                if (! $draft && ! isset($ordered[$quoteOf[$id] ?? ''])) {
                    $deposits[$id][] = $row;
                }

                continue;
            }
            if ($draft || isset($ordered[$quoteOf[$id] ?? ''])) {
                // The deposit invoice itself is not in the list then, so what it paid of this invoice counts here.
                $row['excl_cents'] += $deducted[$invoice->id] ?? 0;
            }
            $rows[$id][] = $row;
            $billed[$id] = ($billed[$id] ?? false) || ! $draft;
        }
        foreach ($deposits as $id => $found) {
            if ($billed[$id] ?? false) {
                $rows[$id] = [...$rows[$id] ?? [], ...$found];
            }
        }

        return $rows;
    }

    /**
     * What was deducted as deposit on these invoices, excl. VAT (negative on a credit note).
     *
     * @param  Collection<int, Invoice>  $invoices
     * @return array<string, int>
     */
    private static function deducted(Collection $invoices): array
    {
        $byId = $invoices->keyBy('id');
        $out = [];
        foreach ($byId->isEmpty() ? [] : InvoiceLine::query()->select(['invoice_id', 'amount_cents', 'vat_rate'])->whereIn('invoice_id', $byId->keys())->where('is_deposit', true)->get() as $line) {
            $invoice = $byId->get($line->invoice_id);
            $vat = $invoice?->prices_incl === true && ! $invoice->vat_reverse_charge ? Money::vatInside($line->amount_cents, $line->vat_rate) : 0;
            $out[$line->invoice_id] = ($out[$line->invoice_id] ?? 0) - ($line->amount_cents - $vat);
        }

        return $out;
    }

    /**
     * The hours of one employee (the owner) in these nacalculaties and what they cost there (Melding: TAK-0403), travel time
     * included. Of a line of hours his part is his share of what was booked on it, so a quantity the administrator corrected
     * is never more than the line holds. Work orders without booked hours of his are left out.
     *
     * @param  list<WorkOrder>  $workOrders
     * @param  array<string, Costing>  $costings
     * @return array<string, array{hundredths: int, cost_cents: int}>
     */
    public function hoursOf(string $userId, array $workOrders, array $costings): array
    {
        $rows = WorkOrderHour::query()->whereIn('work_order_id', array_map(static fn (WorkOrder $workOrder): string => $workOrder->id, $workOrders))
            ->groupBy('work_order_id', 'user_name', 'kind')->selectRaw('work_order_id, user_name, kind, sum(minutes) as minutes, coalesce(sum(minutes) filter (where user_id = ?), 0) as own_minutes', [$userId])
            ->get()->groupBy('work_order_id');
        $out = [];
        foreach ($workOrders as $workOrder) {
            $job = InstallationWork::planned(WorkOrderData::clean($workOrder->data), $workOrder->days);
            $booked = [];
            foreach ($rows->get($workOrder->id, new Collection) as $row) {
                $key = self::hoursKey($job, $row->user_name, $row->kind === 'reistijd');
                [$all, $own] = [$row->getAttribute('minutes'), $row->getAttribute('own_minutes')];
                $booked[$key]['all'] = ($booked[$key]['all'] ?? 0) + (is_numeric($all) ? (int) $all : 0);
                $booked[$key]['own'] = ($booked[$key]['own'] ?? 0) + (is_numeric($own) ? (int) $own : 0);
            }
            $hours = ['hundredths' => 0, 'cost_cents' => 0];
            $all = ['all' => array_sum(array_column($booked, 'all')), 'own' => array_sum(array_column($booked, 'own'))];
            $lines = $costings[$workOrder->id]['lines'] ?? [];
            // The Meerwerk hours that were taken off the booked hours are his too, for his share of everything booked. A nacalculatie
            // made final before that rule still holds all of them on the booked lines.
            $extra = max(0, intdiv($all['all'] * 100, 60) - array_sum(array_column(array_filter($lines, static fn (array $line): bool => isset($booked[$line['key']])), 'actual_hundredths')));
            foreach ($lines as $line) {
                $share = $booked[$line['key']] ?? null;
                $quantity = $line['actual_hundredths'];
                if ($line['kind'] === self::HOURS && $line['origin'] === 'meerwerk') {
                    $share = $all;
                    $quantity = min($quantity, $extra);
                    $extra -= $quantity;
                }
                if ($line['kind'] === self::HOURS && $share !== null && $share['all'] > 0) {
                    $own = (int) round($quantity * $share['own'] / $share['all']);
                    $hours['hundredths'] += $own;
                    $hours['cost_cents'] += self::times($own, $line['unit_cost_cents'] ?? 0);
                }
            }
            if ($hours['hundredths'] > 0) {
                $out[$workOrder->id] = $hours;
            }
        }

        return $out;
    }

    /**
     * The key of the line that booked hours count on: a helper with the same name has a line of his own, travel only on a
     * job with planned travel.
     *
     * @param  PlannedJob|null  $job
     */
    private static function hoursKey(?array $job, string $userName, bool $travel): string
    {
        $name = mb_strtolower(trim($userName));
        foreach ($job['helpers'] ?? [] as $helper) {
            if (mb_strtolower(trim($helper['name'])) === $name) {
                return 'h:'.$helper['id'];
            }
        }

        return $travel && $job !== null ? self::TRAVEL : self::WORK;
    }

    private function hourCost(): int
    {
        return $this->settings->get()['hourly_cost_cents'];
    }

    /**
     * @param  array<int, WorkOrderExtra>  $extras
     */
    private static function extrasCents(array $extras): int
    {
        return array_sum(array_map(static fn (WorkOrderExtra $extra): int => self::times($extra->quantity_hundredths, $extra->unit_price_cents ?? 0), $extras));
    }

    /** Quantity in hundredths × price in cents, rounded to whole cents. */
    private static function times(int $hundredths, int $cents): int
    {
        return (int) round($hundredths * $cents / 100);
    }
}
