<?php

namespace App\Domains\Backups\Jobs;

use App\Domains\Backups\DriveBackup;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * "Nu uploaden" (ADR 0115): one round of the Drive copy in the queue, because an upload can take longer than a web
 * request may. The outcome lands in the log of the screen.
 */
final class SyncDriveJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function handle(DriveBackup $drive): void
    {
        $drive->sync('handmatig');
    }
}
