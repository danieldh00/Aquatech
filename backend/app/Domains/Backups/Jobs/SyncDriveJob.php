<?php

namespace App\Domains\Backups\Jobs;

use App\Domains\Backups\DriveBackup;
use App\Support\Queue\LongQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One round of the Drive copy in the queue (ADR 0115): "Nu uploaden" and the hourly round, because an upload can take
 * longer than a web request may and must not hold up the scheduler (Melding: TAK-0190). Unique per source: a round
 * that is still waiting or running is not queued twice. The outcome lands in the log of the screen.
 */
final class SyncDriveJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    /** Seconds the unique lock holds at most: as long as the job may run. */
    public int $uniqueFor = 1800;

    /**
     * @param  'automatisch'|'handmatig'  $source  `handmatig` (Nu uploaden) or `automatisch` (the hourly round)
     */
    public function __construct(public readonly string $source = 'handmatig')
    {
        $this->onConnection(LongQueue::connection());
    }

    /** One waiting round per source, so "Nu uploaden" is never swallowed by the hourly round. */
    public function uniqueId(): string
    {
        return $this->source;
    }

    public function handle(DriveBackup $drive): void
    {
        $drive->sync($this->source);
    }
}
