<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\BackupHost;
use App\Domains\Backups\BackupStatus;
use App\Domains\Backups\DiskUsage;
use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\RemoteCopy;
use App\Domains\Backups\RestoreTest;
use App\Domains\Backups\ServerBackups;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/admin/backups: the server dumps (read-only), the physical chains and schedule, the last restore and restore
 * test with history, the Drive copy in short and the check of the copy.
 */
final class ShowBackupsController
{
    public function __invoke(ServerBackups $backups, DriveSettings $drive, BackupStatus $status, RestoreTest $restoreTest, DiskUsage $disk, BackupHost $host, RemoteCopy $copy): JsonResponse
    {
        return new JsonResponse(BackupsView::overview($backups, $drive, $status, $restoreTest, $disk, $host, $copy));
    }
}
