<?php

namespace App\Domains\Backups\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Backups\DriveError;
use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\Jobs\CheckDriveJob;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/admin/backups/check/run: "Nu controleren". The check runs in the queue; the screen follows the history.
 */
final class RunCheckController
{
    public function __invoke(Request $request, DriveSettings $drive, AuditLog $audit): JsonResponse
    {
        if (! $drive->connected()) {
            throw new DriveError('not_connected', 'Er is geen verbinding met Google Drive.', 409);
        }
        CheckDriveJob::dispatch();
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('backup_controle.gestart', $actor->id);

        return new JsonResponse(['queued' => true], 202);
    }
}
