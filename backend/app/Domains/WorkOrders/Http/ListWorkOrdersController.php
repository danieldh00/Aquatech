<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Quotes\DocumentKind;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/workorders: the work orders, searched, filtered and paged on the server; with a period (from/to) the
 * agenda: every work order whose work days touch the period.
 */
final class ListWorkOrdersController
{
    private const array SEARCHED = ['number', 'title', 'customer_name', 'address', 'quote_number', 'web_order_number'];

    public function __invoke(ListWorkOrdersRequest $request, WorkLog $log): JsonResponse
    {
        $query = self::filtered($request, WorkOrder::query()->select(WorkOrder::COLUMNS));
        $page = DocumentKind::select($query, 'work_orders')->orderByRaw('planned_date is null')->orderBy('planned_date')->orderBy('start_time')->orderByDesc('number')
            ->paginate(perPage: max(1, $request->integer('per_page', 50)), page: max(1, $request->integer('page', 1)));

        /** @var list<WorkOrder> $items */
        $items = $page->items();
        $ids = array_map(static fn (WorkOrder $workOrder): string => $workOrder->id, $items);
        $counts = $log->counts($ids);
        $names = self::names(array_values(array_filter(array_map(static fn (WorkOrder $workOrder): ?string => $workOrder->assignee_id, $items))));

        return new JsonResponse([
            'data' => array_map(static fn (WorkOrder $workOrder): array => [...WorkOrderJson::item(
                $workOrder, $counts[$workOrder->id] ?? null, $workOrder->assignee_id === null ? null : ($names[$workOrder->assignee_id] ?? null),
            ), ...DocumentKind::of($workOrder)], $items),
            'total' => $page->total(),
            'counts' => self::counts(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
        ]);
    }

    /**
     * The filters of the list (search, status, mine, unplanned, unlinked, quote, period) on a query; the export uses them too.
     *
     * @param  Builder<WorkOrder>  $query
     * @return Builder<WorkOrder>
     */
    public static function filtered(ListWorkOrdersRequest $request, Builder $query): Builder
    {
        /** @var User $user */
        $user = $request->user();
        $query->whereNull('deleted_at');
        // Archive (like the old app): hidden unless asked for; the agenda and the quote link always see everything.
        $archive = $request->string('archief')->toString();
        if ($archive === 'alleen') {
            $query->whereNotNull('archived_at');
        } elseif ($archive !== 'toon' && ! $request->filled('from') && ! $request->filled('quote_id')) {
            $query->whereNull('archived_at');
        }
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
        if ($request->boolean('unlinked')) {
            $query->whereNull('customer_id')->where('status', '!=', WorkOrder::CANCELLED);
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

        return DocumentKind::filter($query, 'work_orders', $request->string('sales_kind')->toString());
    }

    /**
     * The tiles above the list: per status, the open ones planned in the next 7 days and those without a customer record.
     *
     * @return array{open: int, gepland: int, bezig: int, gereed: int, geannuleerd: int, soon: int, unlinked: int}
     */
    public static function counts(): array
    {
        $today = CarbonImmutable::now('Europe/Amsterdam')->toDateString();
        $row = WorkOrder::query()->whereNull('deleted_at')->whereNull('archived_at')->toBase()->selectRaw(
            "count(*) filter (where status = 'open') as open, count(*) filter (where status = 'gepland') as gepland,
             count(*) filter (where status = 'bezig') as bezig, count(*) filter (where status = 'gereed') as gereed,
             count(*) filter (where status = 'geannuleerd') as geannuleerd,
             count(*) filter (where status in ('open','gepland','bezig') and planned_date between ?::date and (?::date + 7)) as soon,
             count(*) filter (where customer_id is null and status <> 'geannuleerd') as unlinked", [$today, $today],
        )->first();

        /** @var array<string, mixed> $values */
        $values = $row === null ? [] : (array) $row;
        $count = static fn (string $key): int => is_numeric($values[$key] ?? null) ? (int) $values[$key] : 0;

        return [
            'open' => $count('open'), 'gepland' => $count('gepland'), 'bezig' => $count('bezig'),
            'gereed' => $count('gereed'), 'geannuleerd' => $count('geannuleerd'),
            'soon' => $count('soon'), 'unlinked' => $count('unlinked'),
        ];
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
