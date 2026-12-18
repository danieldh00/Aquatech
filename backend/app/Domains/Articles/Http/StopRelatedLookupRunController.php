<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Related\RelatedLookupRun;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stops the running "Past bij" AI round.
 */
final class StopRelatedLookupRunController
{
    public function __invoke(Request $request, RelatedLookupRun $run, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $run->stop();
        $audit->record('articles.related_lookup_run_stopped', $user->id, []);

        return new JsonResponse($run->status());
    }
}
