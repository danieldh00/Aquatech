<?php

namespace App\Domains\Webshop\Orders\Jobs;

use App\Domains\Webshop\Orders\UnpaidOrders;
use App\Support\Queue\LongQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One round that lets unpaid online orders lapse (ADR 0046); asks Mollie about a payment that still runs.
 * On the queue for long work, so a slow answer never holds up the scheduler (Melding: TAK-0337). Unique: a round that
 * still waits or runs is not queued twice.
 */
final class ExpireUnpaidOrdersJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    /** Seconds the unique lock holds at most, so a round that was killed does not block the next ones for long. */
    public int $uniqueFor = 3600;

    public function __construct()
    {
        $this->onConnection(LongQueue::connection());
    }

    public function handle(UnpaidOrders $orders): void
    {
        $orders->expire();
    }
}
