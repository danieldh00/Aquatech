<?php

namespace App\Domains\Backups\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Backups\DriveConnector;
use App\Domains\Backups\DriveError;
use App\Domains\Backups\DriveSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/admin/backups/drive/callback: the end of connecting; the tokens are fetched and kept encrypted.
 */
final class DriveCallbackController
{
    public function __invoke(DriveCallbackRequest $request, DriveConnector $connector, DriveSettings $drive, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($request->filled('error')) {
            $drive->record(false, 'verbinden', 'Verbinden is afgebroken of geweigerd bij Google', 'handmatig');

            throw new DriveError('refused', 'Verbinden is afgebroken of geweigerd bij Google.', 409);
        }
        $connector->finish($request->string('state')->toString(), $request->string('code')->toString(), $user);
        $audit->record('backup_drive.verbonden', $user->id);

        return new JsonResponse(['drive' => BackupsView::drive($drive)]);
    }
}
