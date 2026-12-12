<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\DriveBackup;
use App\Domains\Backups\DriveError;
use App\Domains\Backups\DriveSettings;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/admin/backups/drive/test: checks token, folder and listing without uploading anything.
 */
final class TestDriveController
{
    public function __invoke(DriveBackup $backup, DriveSettings $drive): JsonResponse
    {
        if (! $drive->connected()) {
            throw new DriveError('not_connected', 'Er is geen verbinding met Google Drive.', 409);
        }
        $result = $backup->test();

        return new JsonResponse(['ok' => $result['ok'], 'message' => $result['message'], 'drive' => BackupsView::drive($drive)], $result['ok'] ? 200 : 422);
    }
}
