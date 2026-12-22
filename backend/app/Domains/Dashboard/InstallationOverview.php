<?php

namespace App\Domains\Dashboard;

use App\Domains\Quotes\Quote;
use App\Domains\Settings\Modules;
use App\Domains\WorkOrders\Appointments;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderData;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The start page "Installatie" (TAK-0351): the counters, the work orders of today and the rest of this week, and the
 * accepted quotes that have no work order yet. Every block follows its own right and module and is null when this user
 * may not see it. The page never carries a price, a total or an hourly rate. A new block is one more key here.
 */
final class InstallationOverview
{
    /** Rows per list; the counters always count everything. */
    private const int LIST_LIMIT = 50;

    public function __construct(private readonly Modules $modules) {}

    /**
     * @return array{
     *   today: string,
     *   work_orders: array{counts: array{today: int, open: int, unplanned: int}, week: list<array<string, mixed>>}|null,
     *   quotes: array{count: int, items: list<array{id: string, number: string, title: string, customer_name: string, accepted_on: string|null}>}|null
     * }
     */
    public function for(User $user): array
    {
        $today = Appointments::today();

        return [
            'today' => $today,
            'work_orders' => $user->hasRight('werkorders.inzien') && $this->modules->isOn('werkorders') ? $this->workOrders($today) : null,
            'quotes' => $user->hasRight('offertes.inzien') && $this->modules->isOn('offertes') && $this->modules->isOn('werkorders') ? $this->quotes($user) : null,
        ];
    }

    /**
     * @return array{counts: array{today: int, open: int, unplanned: int}, week: list<array<string, mixed>>}
     */
    private function workOrders(string $today): array
    {
        $sunday = CarbonImmutable::parse($today)->endOfWeek(CarbonImmutable::SUNDAY)->toDateString();
        $open = WorkOrder::query()->whereNull('deleted_at')->whereNull('archived_at')->whereIn('status', WorkOrder::OPEN_STATUSES);

        // A work order of several days starts at most 30 days before its last day (20 work days plus weekends).
        $planned = WorkOrder::query()->whereNull('deleted_at')->whereNull('archived_at')->where('status', '<>', WorkOrder::CANCELLED)
            ->where('planned_date', '<=', $sunday)->whereRaw("planned_date >= (?::date - interval '30 days')", [$today])
            ->get(['id', 'number', 'status', 'title', 'customer_name', 'address', 'assignee_id', 'planned_date', 'start_time', 'days']);

        $rows = [];
        $onToday = 0;
        foreach ($planned as $workOrder) {
            $days = array_values(array_filter(
                WorkOrderData::workDays((string) $workOrder->planned_date?->toDateString(), $workOrder->days),
                static fn (string $day): bool => $day >= $today && $day <= $sunday,
            ));
            if ($days === []) {
                continue;
            }
            $onToday += $days[0] === $today ? 1 : 0;
            $rows[] = ['day' => $days[0], 'workOrder' => $workOrder];
        }
        usort($rows, static fn (array $left, array $right): int => [$left['day'], $left['workOrder']->start_time ?? '99', $left['workOrder']->number]
            <=> [$right['day'], $right['workOrder']->start_time ?? '99', $right['workOrder']->number]);
        $rows = array_slice($rows, 0, self::LIST_LIMIT);

        $names = User::query()->whereIn('id', array_filter(array_map(static fn (array $row): ?string => $row['workOrder']->assignee_id, $rows)))->pluck('name', 'id');

        return [
            'counts' => ['today' => $onToday, 'open' => (clone $open)->count(), 'unplanned' => (clone $open)->whereNull('planned_date')->count()],
            'week' => array_map(static fn (array $row): array => [
                'id' => $row['workOrder']->id,
                'number' => $row['workOrder']->number,
                'status' => $row['workOrder']->status,
                'status_label' => WorkOrder::STATUSES[$row['workOrder']->status] ?? $row['workOrder']->status,
                'title' => $row['workOrder']->title,
                'customer_name' => $row['workOrder']->customer_name,
                'address' => $row['workOrder']->address,
                'assignee_name' => $names[$row['workOrder']->assignee_id ?? ''] ?? null,
                // The first day of the job that is still to come this week, not always its start date.
                'day' => $row['day'],
                'start_time' => $row['workOrder']->start_time,
            ], $rows),
        ];
    }

    /**
     * Accepted Installatie quotes without a (not deleted) work order, the longest waiting first. Without `offertes.alle` only the own quotes.
     *
     * @return array{count: int, items: list<array{id: string, number: string, title: string, customer_name: string, accepted_on: string|null}>}
     */
    private function quotes(User $user): array
    {
        $query = Quote::query()->alive()->whereNull('archived_at')->where('status', Quote::ACCEPTED)->where('kind', Quote::INSTALLATION)
            ->whereNotIn('id', WorkOrder::query()->whereNull('deleted_at')->whereNotNull('quote_id')->select('quote_id'))
            ->when(! $user->hasRight('offertes.alle'), static fn (Builder $own): Builder => $own->where('owner_id', $user->id));

        $items = [];
        foreach ((clone $query)->orderByRaw('responded_at nulls first')->orderBy('number')->limit(self::LIST_LIMIT)->get(['id', 'number', 'title', 'customer_name', 'responded_at']) as $quote) {
            $items[] = [
                'id' => $quote->id, 'number' => $quote->number, 'title' => $quote->title, 'customer_name' => $quote->customer_name,
                'accepted_on' => $quote->responded_at?->setTimezone('Europe/Amsterdam')->toDateString(),
            ];
        }

        return ['count' => $query->count(), 'items' => $items];
    }
}
