<?php

namespace App\Domains\Purchasing\Parcels;

use App\Support\Queue\LongQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One round along the carriers (Melding: TAK-0649): every hour and right after a parcel was entered. Carries nothing, so no
 * data of an order is on the queue.
 */
final class FollowParcelsJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public int $uniqueFor = 3600;

    public function __construct()
    {
        $this->onConnection(LongQueue::connection());
        $this->afterCommit();
    }

    public function handle(ParcelTracking $tracking): void
    {
        $tracking->round();
    }
}
