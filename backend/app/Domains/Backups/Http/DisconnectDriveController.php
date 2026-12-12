<?php

namespace App\Domains\Backups\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Backups\DriveConnector;
use App\Domains\Backups\DriveSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/admin/backups/drive/disconnect: withdraws the permission at Google (best effort) and wipes the token here.
 * The back-ups already on Drive stay there.
 */
final class DisconnectDriveController
{
    public function __invoke(Request $request, DriveConnector $connector, DriveSettings $drive, AuditLog $audit): JsonResponse
    {
        $revoked = $connector->disconnect();
        /** @var User $user */
        $user = $request->user();
        $audit->record('backup_drive.verbroken', $user->id, ['revoked' => $revoked]);

        return new JsonResponse(['revoked' => $revoked, 'drive' => BackupsView::drive($drive)]);
    }
}
