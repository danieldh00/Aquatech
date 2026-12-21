<?php

namespace App\Domains\Backups\Pull\Http;

use App\Domains\Backups\DriveError;
use App\Domains\Backups\Pull\BackupPull;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/backups/latest?kind=dump|base (pull API, ADR 0165): the newest backup of a kind for the restore test on the
 * home Proxmox, with the WAL names a replay needs (`base`) and the counts of production. 404 when there is none.
 */
final class LatestBackupController
{
    public function __invoke(LatestBackupRequest $request, BackupPull $pull): JsonResponse
    {
        /** @var 'dump'|'base' $kind */
        $kind = $request->validated('kind');
        try {
            $latest = $pull->latest($kind);
        } catch (DriveError $error) {
            return new JsonResponse(['message' => $error->getMessage(), 'code' => 'drive_error'], 502, ['Cache-Control' => 'no-store']);
        }
        if ($latest === null) {
            return new JsonResponse(['message' => 'Er is nog geen back-up van deze soort.', 'code' => 'not_found'], 404, ['Cache-Control' => 'no-store']);
        }

        return new JsonResponse($latest, 200, ['Cache-Control' => 'no-store']);
    }
}
