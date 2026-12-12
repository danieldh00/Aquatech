<?php

namespace App\Domains\Monitoring\Http;

use Illuminate\Http\JsonResponse;

/** GET /api/admin/monitoring/incidents: a page of the history, newest first. */
final class ListIncidentsController
{
    public function __invoke(ListIncidentsRequest $request): JsonResponse
    {
        $limit = $request->has('limit') ? $request->integer('limit') : MonitoringView::HISTORY_PAGE;

        return new JsonResponse(MonitoringView::page($request->state(), $request->before(), $limit), 200, ['Cache-Control' => 'no-store']);
    }
}
