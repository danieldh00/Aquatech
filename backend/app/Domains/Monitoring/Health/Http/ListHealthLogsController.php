<?php

namespace App\Domains\Monitoring\Health\Http;

use App\Domains\Monitoring\Health\HealthLog;
use Illuminate\Http\JsonResponse;

/**
 * GET /health/logs (nginx hands it to /api/health/logs), contract v1 (Melding: TAK-0314): urgent entries, oldest
 * first, from the scrubbed health log store. Without new entries `next_cursor` is the cursor that was given.
 */
final class ListHealthLogsController
{
    public function __invoke(ListHealthLogsRequest $request, HealthLog $log): JsonResponse
    {
        $page = $log->read($request->minLevel(), $request->cursor(), $request->since(), $request->limit());

        return new JsonResponse(['contract' => 1, ...$page], 200, ['Cache-Control' => 'no-store']);
    }
}
