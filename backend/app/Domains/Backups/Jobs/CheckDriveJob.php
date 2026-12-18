<?php

namespace App\Domains\Backups\Jobs;

use App\Domains\Backups\DriveCheck;
use App\Support\Queue\LongQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The check of the Drive copy in the queue (ADR 0115): "Nu controleren" and the scheduled check, because downloading
 * takes longer than a web request may and must not hold up the scheduler (Melding: TAK-0190). The outcome lands in the
 * history of the screen.
 */
final class CheckDriveJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    /** Seconds the unique lock holds at most: as long as the job may run. */
    public int $uniqueFor = 3600;

    /**
     * @param  'schema'|'handmatig'  $trigger  `schema` = the scheduler found the check due, `handmatig` = "Nu controleren"
     */
    public function __construct(public readonly string $trigger = 'handmatig')
    {
        $this->onConnection(LongQueue::connection());
    }

    /** One waiting check per trigger, so "Nu controleren" is never swallowed by a scheduled one. */
    public function uniqueId(): string
    {
        return $this->trigger;
    }

    public function handle(DriveCheck $check): void
    {
        $check->run($this->trigger);
    }
}
