<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/workorders: the work orders, searched, filtered and paged on the server; with a period (from/to) the
 * agenda: every work order whose work days touch the period.
 */
final class ListWorkOrdersController
{
    private const array SEARCHED = ['number', 'title', 'customer_name', 'address', 'quote_number'];

    public function __invoke(ListWorkOrdersRequest $request, WorkLog $log): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $query = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereNull('deleted_at');
        foreach ($request->words() as $word) {
            $pattern = '%'.addcslashes($word, '%_\\').'%';
            $query->where(function (Builder $match) use ($pattern): void {
                foreach (self::SEARCHED as $column) {
                    $match->orWhereLike($column, $pattern);
                }
            });
        }
        $status = $request->string('status')->toString();
        if ($status === 'open_all') {
            $query->whereIn('status', WorkOrder::OPEN_STATUSES);
        } elseif ($status !== '') {
            $query->where('status', $status);
        }
        if ($request->boolean('mine')) {
            $query->where('assignee_id', $user->id);
        }
        if ($request->boolean('unplanned')) {
            $query->whereNull('planned_date')->whereIn('status', WorkOrder::OPEN_STATUSES);
        }
        if ($request->filled('quote_id')) {
            $query->where('quote_id', $request->string('quote_id')->toString());
        }
        if ($request->filled('from') && $request->filled('to')) {
            // A work order of several days starts at most 30 days before the period (20 work days plus weekends).
            $from = $request->string('from')->toString();
            $to = $request->string('to')->toString();
            $query->whereNotNull('planned_date')->where('planned_date', '<=', $to)
                ->whereRaw("planned_date >= (?::date - interval '30 days')", [$from]);
        }
        $page = $query->orderByRaw('planned_date is null')->orderBy('planned_date')->orderBy('start_time')->orderByDesc('number')
            ->paginate(perPage: max(1, $request->integer('per_page', 50)), page: max(1, $request->integer('page', 1)));

        /** @var list<WorkOrder> $items */
        $items = $page->items();
        $ids = array_map(static fn (WorkOrder $workOrder): string => $workOrder->id, $items);
        $counts = $log->counts($ids);
        $names = self::names(array_values(array_filter(array_map(static fn (WorkOrder $workOrder): ?string => $workOrder->assignee_id, $items))));

        return new JsonResponse([
            'data' => array_map(static fn (WorkOrder $workOrder): array => WorkOrderJson::item(
                $workOrder, $counts[$workOrder->id] ?? null, $workOrder->assignee_id === null ? null : ($names[$workOrder->assignee_id] ?? null),
            ), $items),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
        ]);
    }

    /**
     * Names of users by id, in one query.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public static function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $names = [];
        foreach (User::query()->whereIn('id', array_values(array_unique($ids)))->get(['id', 'name']) as $user) {
            $names[$user->id] = $user->name;
        }

        return $names;
    }
}
