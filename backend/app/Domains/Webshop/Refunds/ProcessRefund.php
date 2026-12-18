<?php

namespace App\Domains\Webshop\Refunds;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Sends one refund to the provider (ADR 0058). In the queue, because only the queue worker and the scheduler may call
 * out. A failure stays on the row; the scheduler (Refunds::reconcile) sends it again later.
 */
final class ProcessRefund implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    public function __construct(public readonly string $refundId) {}

    public function handle(Refunds $refunds): void
    {
        $refunds->send($this->refundId);
    }
}
