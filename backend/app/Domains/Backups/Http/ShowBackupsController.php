<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\BackupStatus;
use App\Domains\Backups\DiskUsage;
use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\RestoreTest;
use App\Domains\Backups\ServerBackups;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/admin/backups: the server dumps (read-only), the Drive copy in short and the check of the copy.
 */
final class ShowBackupsController
{
    public function __invoke(ServerBackups $backups, DriveSettings $drive, BackupStatus $status, RestoreTest $restoreTest, DiskUsage $disk): JsonResponse
    {
        return new JsonResponse(BackupsView::overview($backups, $drive, $status, $restoreTest, $disk));
    }
}
