<?php

namespace App\Domains\WorkOrders;

use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Resultaat per project" (Melding: TAK-0357, ADR 0170): what every finished work order brought in and cost, grouped per
 * quote, plan or sales order. The figures come from the nacalculatie itself (WorkOrderCosting::forMany), so both screens
 * always say the same.
 *
 * @phpstan-type Filters array{from?: string|null, to?: string|null, search?: string, status?: string|null}
 * @phpstan-type Figures array{revenue_cents: int, cost_cents: int, materials_cents: int, labour_cents: int, other_cents: int, planned_cost_cents: int, margin_cents: int, margin_bp: int|null}
 * @phpstan-type ResultRow array{id: string, number: string, title: string, customer_name: string, completed_on: string|null, status: string, complete: bool, revenue_source: string, revenue_cents: int, cost_cents: int, materials_cents: int, labour_cents: int, other_cents: int, planned_cost_cents: int, margin_cents: int, margin_bp: int|null}
 * @phpstan-type ResultGroup array{key: string, label: string, customer_name: string, rows: list<ResultRow>, totals: Figures}
 * @phpstan-type Report array{groups: list<ResultGroup>, totals: Figures, count: int, truncated: bool}
 */
final class WorkOrderResults
{
    public const int LIMIT = 500;

    public function __construct(private readonly WorkOrderCosting $costing, private readonly XlsxWriter $writer) {}

    /**
     * The finished work orders that match, newest first, at most LIMIT.
     *
     * @param  Filters  $filters
     * @return Report
     */
    public function report(array $filters): array
    {
        $workOrders = array_values($this->query($filters)->orderByDesc('completed_at')->orderByDesc('number')->limit(self::LIMIT + 1)->get()->all());
        $truncated = count($workOrders) > self::LIMIT;
        $workOrders = array_slice($workOrders, 0, self::LIMIT);
        $costings = $this->costing->forMany($workOrders);
        /** @var array<string, array{key: string, label: string, customer_name: string, rows: list<ResultRow>}> $groups */
        $groups = [];
        $all = [];
        foreach ($workOrders as $workOrder) {
            $costing = $costings[$workOrder->id];
            $row = [
                'id' => $workOrder->id, 'number' => $workOrder->number, 'title' => $workOrder->title, 'customer_name' => $workOrder->customer_name,
                'completed_on' => $workOrder->completed_at?->timezone('Europe/Amsterdam')->toDateString(),
                'status' => $costing['status'], 'complete' => $costing['cost']['complete'], 'revenue_source' => $costing['revenue_source'],
                'revenue_cents' => $costing['revenue_cents'], 'cost_cents' => $costing['cost']['total_cents'],
                'materials_cents' => $costing['cost']['materials_cents'], 'labour_cents' => $costing['cost']['labour_cents'], 'other_cents' => $costing['cost']['other_cents'],
                'planned_cost_cents' => $costing['planned']['total_cents'], 'margin_cents' => $costing['margin_cents'], 'margin_bp' => $costing['margin_bp'],
            ];
            [$key, $label] = match (true) {
                $workOrder->quote_id !== null => ['offerte:'.$workOrder->quote_id, 'Offerte '.$workOrder->quote_number],
                $workOrder->web_order_id !== null => ['bestelling:'.$workOrder->web_order_id, 'Bestelling '.$workOrder->web_order_number],
                $workOrder->plan_id !== null => ['plan:'.$workOrder->plan_id, 'Plan '.$workOrder->plan_title],
                default => ['werkorder:'.$workOrder->id, 'Zonder offerte'],
            };
            $groups[$key] ??= ['key' => $key, 'label' => $label, 'customer_name' => $workOrder->customer_name, 'rows' => []];
            $groups[$key]['rows'][] = $row;
            $all[] = $row;
        }

        return [
            'groups' => array_map(static fn (array $group): array => [...$group, 'totals' => self::totals($group['rows'])], array_values($groups)),
            'totals' => self::totals($all), 'count' => count($all), 'truncated' => $truncated,
        ];
    }

    /**
     * The same report as .xlsx: one line per work order, a subtotal per project with more than one, and the total.
     *
     * @param  Filters  $filters
     */
    public function workbook(array $filters): string
    {
        $report = $this->report($filters);
        $euro = static fn (int $cents): float => $cents / 100;
        /** @param  Figures  $row */
        $figures = static fn (array $row): array => [
            $euro($row['revenue_cents']), $euro($row['materials_cents']), $euro($row['labour_cents']), $euro($row['other_cents']), $euro($row['cost_cents']), $euro($row['planned_cost_cents']),
            $euro($row['cost_cents'] - $row['planned_cost_cents']), $euro($row['margin_cents']), $row['margin_bp'] === null ? null : $row['margin_bp'] / 100,
        ];
        $rows = [];
        foreach ($report['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $rows[] = [
                    $group['label'], $row['number'], $row['customer_name'], $row['title'], $row['completed_on'] === null ? '' : date('d-m-Y', (int) strtotime($row['completed_on'])),
                    $row['status'] === WorkOrderCostingRecord::FINAL ? 'Definitief' : 'Concept', ...$figures($row),
                ];
            }
            if (count($group['rows']) > 1) {
                $rows[] = [$group['label'], 'Subtotaal', $group['customer_name'], '', '', '', ...$figures($group['totals'])];
            }
        }
        $rows[] = ['Totaal', '', '', '', '', '', ...$figures($report['totals'])];
        if ($report['truncated']) {
            $rows[] = ['Let op: alleen de laatste '.self::LIMIT.' werkorders. Kies een kortere periode.', ...array_fill(0, 14, null)];
        }

        return $this->writer->build([['name' => 'Resultaat per project', 'header' => [
            'Project', 'Werkorder', 'Klant', 'Omschrijving', 'Afgerond', 'Nacalculatie', 'Opbrengst', 'Kosten materiaal', 'Kosten uren', 'Overige kosten', 'Kosten totaal', 'Kosten gepland', 'Verschil met planning', 'Marge', 'Marge %',
        ], 'rows' => $rows]]);
    }

    /**
     * @param  Filters  $filters
     * @return Builder<WorkOrder>
     */
    private function query(array $filters): Builder
    {
        $query = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereNull('deleted_at')->where('status', WorkOrder::DONE);
        if (($filters['from'] ?? null) !== null) {
            $query->whereRaw("(completed_at at time zone 'Europe/Amsterdam')::date >= ?::date", [$filters['from']]);
        }
        if (($filters['to'] ?? null) !== null) {
            $query->whereRaw("(completed_at at time zone 'Europe/Amsterdam')::date <= ?::date", [$filters['to']]);
        }
        foreach (array_slice(preg_split('/\s+/u', trim($filters['search'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5) as $word) {
            $pattern = '%'.addcslashes($word, '%_\\').'%';
            $query->where(static function (Builder $match) use ($pattern): void {
                foreach (['number', 'title', 'customer_name', 'quote_number', 'web_order_number', 'plan_title'] as $column) {
                    $match->orWhereLike($column, $pattern);
                }
            });
        }
        $final = WorkOrderCostingRecord::query()->select('work_order_id')->where('status', WorkOrderCostingRecord::FINAL);
        match ($filters['status'] ?? null) {
            WorkOrderCostingRecord::FINAL => $query->whereIn('id', $final),
            WorkOrderCostingRecord::CONCEPT => $query->whereNotIn('id', $final),
            default => null,
        };

        return $query;
    }

    /**
     * @param  list<ResultRow>  $rows
     * @return Figures
     */
    private static function totals(array $rows): array
    {
        $sum = static fn (string $field): int => (int) array_sum(array_column($rows, $field));
        $revenue = $sum('revenue_cents');
        $margin = $sum('margin_cents');

        return [
            'revenue_cents' => $revenue, 'cost_cents' => $sum('cost_cents'), 'materials_cents' => $sum('materials_cents'), 'labour_cents' => $sum('labour_cents'),
            'other_cents' => $sum('other_cents'), 'planned_cost_cents' => $sum('planned_cost_cents'), 'margin_cents' => $margin,
            'margin_bp' => $revenue > 0 ? (int) round($margin * 10000 / $revenue) : null,
        ];
    }
}
