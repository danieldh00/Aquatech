<?php

namespace App\Domains\Purchasing\Shipments\Transport\Go\Jobs;

use App\Domains\Purchasing\Shipments\Transport\Go\GoTracking;
use App\Support\Queue\LongQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One round that asks GO! Express for the last status of registered transport orders (TAK-0035).
 * On the queue for long work, so a slow answer never holds up the scheduler (Melding: TAK-0337). Unique: a round that
 * still waits or runs is not queued twice.
 */
final class PollGoStatusJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 1200;

    /** Seconds the unique lock holds at most, so a round that was killed does not block the next ones for long. */
    public int $uniqueFor = 3600;

    public function __construct()
    {
        $this->onConnection(LongQueue::connection());
    }

    public function handle(GoTracking $tracking): void
    {
        $tracking->poll();
    }
}
