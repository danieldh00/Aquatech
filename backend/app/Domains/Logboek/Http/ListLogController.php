<?php

namespace App\Domains\Logboek\Http;

use App\Domains\Logboek\AppLogEntry;
use Illuminate\Http\JsonResponse;

/** GET /api/admin/logs: a page of the Logboek, newest first. */
final class ListLogController
{
    public function __invoke(LogFilterRequest $request): JsonResponse
    {
        $perPage = $request->integer('per_page', 50);
        $page = $request->logQuery()->paginate($perPage, ['id', 'logged_at', 'level', 'source', 'message', 'error_id', 'request_id', 'duration_ms']);

        return new JsonResponse([
            'data' => $page->getCollection()->map(static fn (AppLogEntry $line): array => [
                'id' => $line->id,
                'logged_at' => $line->logged_at->toIso8601String(),
                'level' => $line->level,
                'source' => $line->source,
                'message' => $line->message,
                'error_id' => $line->error_id,
                'request_id' => $line->request_id,
                'duration_ms' => $line->duration_ms,
            ])->all(),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $perPage,
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
