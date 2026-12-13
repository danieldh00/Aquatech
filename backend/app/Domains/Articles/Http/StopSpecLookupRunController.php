<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Specs\SpecLookupRun;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stops the running bulk lookup round.
 */
final class StopSpecLookupRunController
{
    public function __invoke(Request $request, SpecLookupRun $run, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $run->stop();
        $audit->record('articles.spec_lookup_run_stopped', $user->id, []);

        return new JsonResponse($run->status());
    }
}
