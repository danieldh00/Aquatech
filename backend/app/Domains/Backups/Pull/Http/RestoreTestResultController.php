<?php

namespace App\Domains\Backups\Pull\Http;

use App\Domains\Backups\RestoreTest;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/backups/restore-test-result (pull API, ADR 0165): the restore test on the home Proxmox reports a run; it
 * shows in Beheer > Systeem > Back-ups > Hersteltest and Bewaking checks its age, as for servertaak 0007.
 */
final class RestoreTestResultController
{
    public function __invoke(RestoreTestResultRequest $request, RestoreTest $restoreTest): JsonResponse
    {
        $run = $restoreTest->record($request->validated());

        return new JsonResponse(['state' => $run['state'], 'started_at' => $run['started_at']], 201, ['Cache-Control' => 'no-store']);
    }
}
