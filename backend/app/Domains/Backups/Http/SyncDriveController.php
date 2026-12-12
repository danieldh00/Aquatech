<?php

namespace App\Domains\Backups\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Backups\DriveError;
use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\Jobs\SyncDriveJob;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/admin/backups/drive/sync: "Nu uploaden". The round runs in the queue; the screen follows the log.
 */
final class SyncDriveController
{
    public function __invoke(Request $request, DriveSettings $drive, AuditLog $audit): JsonResponse
    {
        if (! $drive->connected()) {
            throw new DriveError('not_connected', 'Er is geen verbinding met Google Drive.', 409);
        }
        SyncDriveJob::dispatch();
        /** @var User $user */
        $user = $request->user();
        $audit->record('backup_drive.uploaden_gestart', $user->id);

        return new JsonResponse(['queued' => true], 202);
    }
}
