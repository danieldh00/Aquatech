<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Related\RelatedLookupRun;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Starts a "Past bij" AI round for articles without links (queued on the worker).
 */
final class StartRelatedLookupRunController
{
    public function __invoke(Request $request, RelatedLookupRun $run, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $limit = $request->integer('limit', RelatedLookupRun::MAX_ARTICLES);
        $queued = $run->start($limit);
        if ($queued === null) {
            return new JsonResponse(['message' => 'Er loopt al een ronde. Wacht tot die klaar is of stop hem.', 'code' => 'already_running'], 409);
        }
        $audit->record('articles.related_lookup_run_started', $user->id, ['articles' => count($queued)]);

        return new JsonResponse($run->status(), 202);
    }
}
