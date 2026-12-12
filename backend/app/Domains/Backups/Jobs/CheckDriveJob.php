<?php

namespace App\Domains\Backups\Jobs;

use App\Domains\Backups\DriveCheck;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * "Nu controleren" (ADR 0115): the check of the Drive copy in the queue (downloading takes longer than a web request
 * may). The outcome lands in the history of the screen.
 */
final class CheckDriveJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function handle(DriveCheck $check): void
    {
        $check->run('handmatig');
    }
}
