<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\PlanHistory;
use App\Domains\Planner\PlanView;
use Illuminate\Http\JsonResponse;
use stdClass;

/** GET /api/admin/plan-requests: a page of the timeline of all plans (Beheer > Aanvragen), newest first. */
final class ListPlanRequestsController
{
    public function __invoke(PlanRequestFilterRequest $request): JsonResponse
    {
        $perPage = $request->integer('per_page', 50);
        $page = $request->requestQuery()->paginate($perPage);
        /** @var list<PlanHistory> $entries */
        $entries = $page->getCollection()->all();
        $names = PlanView::names(array_values(array_unique(array_filter(array_map(static fn (PlanHistory $entry): ?string => $entry->user_id, $entries)))));

        return new JsonResponse([
            'data' => array_map(static fn (PlanHistory $entry): array => [
                'id' => $entry->id,
                'plan_id' => $entry->plan_id,
                'action' => $entry->action,
                'title' => $entry->title,
                'customer' => self::text($entry, 'customer_name'),
                'address' => self::text($entry, 'address'),
                'user' => $entry->user_id === null ? null : ['id' => $entry->user_id, 'displayName' => $names[$entry->user_id] ?? 'Verwijderde gebruiker'],
                'summary' => $entry->summary === [] ? new stdClass : $entry->summary,
                'has_snapshot' => (bool) $entry->getAttribute('has_snapshot'),
                'plan_deleted' => $entry->getAttribute('plan_row_id') === null || $entry->getAttribute('plan_deleted_at') !== null,
                'created_at' => $entry->created_at?->toIso8601String(),
                'updated_at' => $entry->updated_at?->toIso8601String(),
            ], $entries),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $perPage,
        ], 200, ['Cache-Control' => 'no-store']);
    }

    private static function text(PlanHistory $entry, string $column): string
    {
        $value = $entry->getAttribute($column);

        return is_string($value) ? $value : '';
    }
}
