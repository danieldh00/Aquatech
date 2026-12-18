<?php

namespace App\Domains\Backups\Jobs;

use App\Domains\Backups\DriveFetch;
use App\Support\Queue\LongQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Fetches a backup from Google Drive to the server for a restore (ADR 0156); in the queue because a dump can be large.
 */
final class FetchDriveBackupJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    /** Seconds the unique lock holds at most: as long as the job may run. */
    public int $uniqueFor = 3600;

    public function __construct(public readonly string $fileId, public readonly ?string $hmacId, public readonly string $name, public readonly string $label)
    {
        $this->onConnection(LongQueue::connection());
    }

    /** One fetch per Drive file at a time. */
    public function uniqueId(): string
    {
        return $this->fileId;
    }

    public function handle(DriveFetch $fetch): void
    {
        $fetch->fetch($this->fileId, $this->hmacId, $this->name, $this->label);
    }
}
