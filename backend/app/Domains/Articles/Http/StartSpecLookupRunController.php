<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Specs\SpecLookupRun;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Starts a bulk round that looks the specifications up for articles that have none (queued on the worker).
 */
final class StartSpecLookupRunController
{
    public function __invoke(Request $request, SpecLookupRun $run, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $limit = $request->integer('limit', SpecLookupRun::MAX_ARTICLES);
        $queued = $run->start($limit);
        if ($queued === null) {
            return new JsonResponse(['message' => 'Er loopt al een ronde. Wacht tot die klaar is of stop hem.', 'code' => 'already_running'], 409);
        }
        $audit->record('articles.spec_lookup_run_started', $user->id, ['articles' => count($queued)]);

        return new JsonResponse($run->status(), 202);
    }
}
