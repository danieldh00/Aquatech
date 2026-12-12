<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\PlanHistory;
use App\Domains\Planner\PlanView;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * The timeline of a plan (also of a deleted or purged plan), for beheer. Without the snapshots: one copy is
 * fetched with PlanSnapshotController.
 */
final class PlanHistoryController
{
    public function __invoke(string $plan): JsonResponse
    {
        if (! Str::isUuid($plan)) {
            return PlanResponses::notFound();
        }
        $entries = PlanHistory::query()->select([...PlanHistory::COLUMNS])->selectRaw('snapshot is not null as has_snapshot')
            ->where('plan_id', $plan)->orderByDesc('created_at')->orderByDesc('id')->limit(500)->get();
        $names = PlanView::names($entries->pluck('user_id')->filter()->unique()->values()->all());
        $items = [];
        foreach ($entries as $entry) {
            $items[] = [
                'id' => $entry->id,
                'action' => $entry->action,
                'title' => $entry->title,
                'user' => $entry->user_id === null ? null : ['id' => $entry->user_id, 'displayName' => $names[$entry->user_id] ?? 'Verwijderde gebruiker'],
                'summary' => $entry->summary === [] ? new \stdClass : $entry->summary,
                'hasSnapshot' => (bool) $entry->getAttributes()['has_snapshot'],
                'createdAt' => $entry->created_at?->toIso8601String(),
                'updatedAt' => $entry->updated_at?->toIso8601String(),
            ];
        }

        return new JsonResponse(['items' => $items], 200, ['Cache-Control' => 'no-store']);
    }
}
