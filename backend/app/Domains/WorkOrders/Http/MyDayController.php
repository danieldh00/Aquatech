<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\Appointments;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderData;
use App\Domains\WorkOrders\WorkOrderPhotos;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/my-day: the jobs of a day (default today) for the signed-in staff member, or with `all=1` for the whole
 * crew, plus his next job after that day (ADR 0081). A job of several work days is on each of them; cancelled jobs fall
 * away. Contact, phone and the notes for the site come along, so the installer has everything on his phone.
 */
final class MyDayController
{
    public function __invoke(MyDayRequest $request, WorkOrderPhotos $photos): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $date = $request->filled('date') ? $request->string('date')->toString() : Appointments::today();
        $all = $request->boolean('all');

        $query = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereNull('deleted_at')->whereNull('archived_at')
            ->where('status', '<>', WorkOrder::CANCELLED)->whereNotNull('planned_date')->where('planned_date', '<=', $date)
            ->whereRaw("planned_date >= (?::date - interval '30 days')", [$date]);
        if (! $all) {
            $query->where('assignee_id', $user->id);
        }
        $items = [];
        foreach ($query->get() as $workOrder) {
            $days = WorkOrderData::workDays((string) $workOrder->planned_date?->toDateString(), $workOrder->days);
            $index = array_search($date, $days, true);
            if ($index === false) {
                continue;
            }
            $items[] = ['workOrder' => $workOrder, 'day' => $index + 1, 'total' => count($days)];
        }
        usort($items, static fn (array $left, array $right): int => [$left['workOrder']->start_time ?? '99', $left['workOrder']->number] <=> [$right['workOrder']->start_time ?? '99', $right['workOrder']->number]);
        $ids = array_map(static fn (array $item): string => $item['workOrder']->id, $items);
        $counts = $photos->counts($ids);
        $names = ListWorkOrdersController::names(array_values(array_filter(array_map(static fn (array $item): ?string => $item['workOrder']->assignee_id, $items))));

        $next = null;
        if (! $all) {
            $row = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereNull('deleted_at')->whereNull('archived_at')
                ->whereIn('status', WorkOrder::OPEN_STATUSES)->where('assignee_id', $user->id)->where('planned_date', '>', $date)
                ->orderBy('planned_date')->orderBy('number')->first();
            $next = $row === null ? null : WorkOrderJson::item($row, null, $user->name);
        }

        return new JsonResponse([
            'date' => $date,
            'today' => Appointments::today(),
            'all' => $all,
            'items' => array_map(static fn (array $item): array => [
                ...WorkOrderJson::item($item['workOrder'], null, $item['workOrder']->assignee_id === null ? null : ($names[$item['workOrder']->assignee_id] ?? null)),
                'day_number' => $item['day'],
                'total_days' => $item['total'],
                'contact' => $item['workOrder']->customer['contact'] ?? '',
                'phone' => $item['workOrder']->customer['phone'] ?? '',
                'instructions' => $item['workOrder']->instructions,
                'site_notes' => $item['workOrder']->site_notes,
                'photos' => $counts[$item['workOrder']->id] ?? 0,
            ], $items),
            'next' => $next,
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
