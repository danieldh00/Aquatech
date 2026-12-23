<?php

namespace App\Domains\WorkOrders;

use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Resultaat per project" (Melding: TAK-0357, ADR 0170): what every finished work order brought in and cost, grouped per
 * quote, plan or sales order. The figures come from the nacalculatie itself (WorkOrderCosting::forMany), so both screens
 * always say the same.
 *
 * "Marge per eigen uur" (Melding: TAK-0403): what is left per hour of the owner himself, so the margin without the cost of his
 * own hours, divided by those hours. Null without booked hours of the owner; the average counts only projects that have them.
 *
 * @phpstan-type Filters array{from?: string|null, to?: string|null, search?: string, status?: string|null}
 * @phpstan-type Figures array{revenue_cents: int, cost_cents: int, materials_cents: int, labour_cents: int, other_cents: int, planned_cost_cents: int, margin_cents: int, margin_bp: int|null, own_hours_hundredths: int, own_margin_cents: int, margin_per_own_hour_cents: int|null}
 * @phpstan-type ResultRow array{id: string, number: string, title: string, customer_name: string, completed_on: string|null, status: string, complete: bool, revenue_source: string, revenue_cents: int, cost_cents: int, materials_cents: int, labour_cents: int, other_cents: int, planned_cost_cents: int, margin_cents: int, margin_bp: int|null, own_hours_hundredths: int, own_margin_cents: int, margin_per_own_hour_cents: int|null}
 * @phpstan-type ResultGroup array{key: string, label: string, customer_name: string, rows: list<ResultRow>, totals: Figures}
 * @phpstan-type Report array{groups: list<ResultGroup>, totals: Figures, count: int, truncated: bool, owner: array{id: string, name: string}|null}
 */
final class WorkOrderResults
{
    public const int LIMIT = 500;

    private const string OWNER_SETTING = 'projectResults';

    public function __construct(
        private readonly WorkOrderCosting $costing,
        private readonly XlsxWriter $writer,
        private readonly Settings $settings,
        private readonly WorkOrderBook $book,
    ) {}

    /**
     * The employee whose hours are the own hours, or null when none was chosen (or he was removed).
     *
     * @return array{id: string, name: string}|null
     */
    public function owner(): ?array
    {
        $id = $this->settings->array(self::OWNER_SETTING)['user_id'] ?? null;
        $user = is_string($id) ? User::query()->select(['id', 'name'])->find($id) : null;

        return $user === null ? null : ['id' => $user->id, 'name' => $user->name];
    }

    /**
     * Chooses the owner among the staff work orders are assigned to; null for nobody.
     *
     * @throws WorkOrderRefused
     */
    public function setOwner(?string $userId): void
    {
        if ($userId !== null && ! in_array($userId, array_column($this->book->staff(), 'id'), true)) {
            throw WorkOrderRefused::because('invalid_assignee');
        }
        $this->settings->set(self::OWNER_SETTING, ['user_id' => $userId]);
    }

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
        $owner = $this->owner();
        $own = $owner === null ? [] : $this->costing->hoursOf($owner['id'], $workOrders, $costings);
        /** @var array<string, array{key: string, label: string, customer_name: string, rows: list<ResultRow>}> $groups */
        $groups = [];
        foreach ($workOrders as $workOrder) {
            $costing = $costings[$workOrder->id];
            $ownHours = $own[$workOrder->id]['hundredths'] ?? 0;
            $ownMargin = $costing['margin_cents'] + ($own[$workOrder->id]['cost_cents'] ?? 0);
            $row = [
                'id' => $workOrder->id, 'number' => $workOrder->number, 'title' => $workOrder->title, 'customer_name' => $workOrder->customer_name,
                'completed_on' => $workOrder->completed_at?->timezone('Europe/Amsterdam')->toDateString(),
                'status' => $costing['status'], 'complete' => $costing['cost']['complete'], 'revenue_source' => $costing['revenue_source'],
                'revenue_cents' => $costing['revenue_cents'], 'cost_cents' => $costing['cost']['total_cents'],
                'materials_cents' => $costing['cost']['materials_cents'], 'labour_cents' => $costing['cost']['labour_cents'], 'other_cents' => $costing['cost']['other_cents'],
                'planned_cost_cents' => $costing['planned']['total_cents'], 'margin_cents' => $costing['margin_cents'], 'margin_bp' => $costing['margin_bp'],
                'own_hours_hundredths' => $ownHours, 'own_margin_cents' => $ownMargin, 'margin_per_own_hour_cents' => self::perHour($ownMargin, $ownHours),
            ];
            [$key, $label] = match (true) {
                $workOrder->quote_id !== null => ['offerte:'.$workOrder->quote_id, 'Offerte '.$workOrder->quote_number],
                $workOrder->web_order_id !== null => ['bestelling:'.$workOrder->web_order_id, 'Bestelling '.$workOrder->web_order_number],
                $workOrder->plan_id !== null => ['plan:'.$workOrder->plan_id, 'Plan '.$workOrder->plan_title],
                default => ['werkorder:'.$workOrder->id, 'Zonder offerte'],
            };
            $groups[$key] ??= ['key' => $key, 'label' => $label, 'customer_name' => $workOrder->customer_name, 'rows' => []];
            $groups[$key]['rows'][] = $row;
        }

        $groups = array_map(static fn (array $group): array => [...$group, 'totals' => self::totals($group['rows'])], array_values($groups));

        return ['groups' => $groups, 'totals' => self::totals(array_column($groups, 'totals'), true), 'count' => count($workOrders), 'truncated' => $truncated, 'owner' => $owner];
    }

    /**
     * The same report as .xlsx: one line per work order, a subtotal per project with more than one, and the total; and a
     * sheet with what Handel and Installatie brought in.
     *
     * @param  Filters  $filters
     * @param  list<list<string|float|null>>  $perKind  the rows of that sheet
     */
    public function workbook(array $filters, array $perKind = []): string
    {
        $report = $this->report($filters);
        $rows = [];
        foreach ($report['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $rows[] = [
                    $group['label'], $row['number'], $row['customer_name'], $row['title'], $row['completed_on'] === null ? '' : date('d-m-Y', (int) strtotime($row['completed_on'])),
                    $row['status'] === WorkOrderCostingRecord::FINAL ? 'Definitief' : 'Concept', ...self::cells($row),
                ];
            }
            if (count($group['rows']) > 1) {
                $rows[] = [$group['label'], 'Subtotaal', $group['customer_name'], '', '', '', ...self::cells($group['totals'])];
            }
        }
        $rows[] = ['Totaal', '', '', '', '', '', ...self::cells($report['totals'])];
        if ($report['truncated']) {
            $rows[] = ['Let op: alleen de laatste '.self::LIMIT.' werkorders. Kies een kortere periode.', ...array_fill(0, 15, null)];
        }

        return $this->writer->build([['name' => 'Resultaat per project', 'header' => [
            'Project', 'Werkorder', 'Klant', 'Omschrijving', 'Afgerond', 'Nacalculatie', 'Opbrengst', 'Kosten materiaal', 'Kosten uren', 'Overige kosten', 'Kosten totaal', 'Kosten gepland', 'Verschil met planning', 'Marge', 'Marge %', 'Marge per eigen uur',
        ], 'rows' => $rows], ...($perKind === [] ? [] : [['name' => 'Handel en installatie', 'header' => ['Soort', 'Omzet', 'Kosten', 'Marge', 'Marge %', 'Opmerking'], 'rows' => $perKind]])]);
    }

    /**
     * @param  Filters  $filters
     * @return Builder<WorkOrder>
     */
    private function query(array $filters): Builder
    {
        $query = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereNull('deleted_at')->where('status', WorkOrder::DONE);
        if (($filters['from'] ?? null) !== null) {
            $query->where('completed_at', '>=', CarbonImmutable::parse($filters['from'], 'Europe/Amsterdam')->utc());
        }
        if (($filters['to'] ?? null) !== null) {
            $query->where('completed_at', '<', CarbonImmutable::parse($filters['to'], 'Europe/Amsterdam')->addDay()->utc());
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
     * The amounts of a row or a total in euros, in the order of the columns.
     *
     * @param  Figures|ResultRow  $row
     * @return list<float|int|null>
     */
    private static function cells(array $row): array
    {
        $cents = [
            $row['revenue_cents'], $row['materials_cents'], $row['labour_cents'], $row['other_cents'], $row['cost_cents'], $row['planned_cost_cents'],
            $row['cost_cents'] - $row['planned_cost_cents'], $row['margin_cents'],
        ];

        return [...array_map(static fn (int $amount): float => $amount / 100, $cents), $row['margin_bp'] === null ? null : $row['margin_bp'] / 100, $row['margin_per_own_hour_cents'] === null ? null : $row['margin_per_own_hour_cents'] / 100];
    }

    /**
     * The figures of a project from its work orders, or of the report from its projects.
     *
     * @param  list<ResultRow>|list<Figures>  $rows
     * @return Figures
     */
    private static function totals(array $rows, bool $projects = false): array
    {
        $sum = static fn (string $field): int => (int) array_sum(array_column($rows, $field));
        $revenue = $sum('revenue_cents');
        $margin = $sum('margin_cents');
        // The average is over the projects with own hours; within a project all of its work orders count.
        $withHours = $projects ? array_filter($rows, static fn (array $row): bool => $row['own_hours_hundredths'] > 0) : $rows;
        $ownHours = $sum('own_hours_hundredths');
        $ownMargin = (int) array_sum(array_column($withHours, 'own_margin_cents'));

        return [
            'revenue_cents' => $revenue, 'cost_cents' => $sum('cost_cents'), 'materials_cents' => $sum('materials_cents'), 'labour_cents' => $sum('labour_cents'),
            'other_cents' => $sum('other_cents'), 'planned_cost_cents' => $sum('planned_cost_cents'), 'margin_cents' => $margin,
            'margin_bp' => $revenue > 0 ? (int) round($margin * 10000 / $revenue) : null,
            'own_hours_hundredths' => $ownHours, 'own_margin_cents' => $ownMargin, 'margin_per_own_hour_cents' => self::perHour($ownMargin, $ownHours),
        ];
    }

    private static function perHour(int $marginCents, int $hoursHundredths): ?int
    {
        return $hoursHundredths > 0 ? (int) round($marginCents * 100 / $hoursHundredths) : null;
    }
}
