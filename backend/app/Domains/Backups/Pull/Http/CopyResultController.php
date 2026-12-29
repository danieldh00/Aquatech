<?php

namespace App\Domains\Backups\Pull\Http;

use App\Domains\Backups\RemoteCopy;
use Illuminate\Http\Response;

/**
 * POST /api/backups/copy-result (pull API, ADR 0184): the machine at home that keeps the copies reports a round; it
 * shows in Beheer > Systeem > Back-ups and Bewaking warns when the last good round is too long ago.
 */
final class CopyResultController
{
    public function __invoke(CopyResultRequest $request, RemoteCopy $copy): Response
    {
        $copy->record($request->validated());

        return response()->noContent();
    }
}
