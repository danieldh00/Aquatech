<?php

namespace App\Domains\Invoices\Listeners;

use App\Domains\Invoices\WebReturnCreditor;
use App\Domains\Webshop\Returns\WebReturnCompleted;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A completed webshop return gets its credit note (ADR 0052). Queued, so completing the return never waits on it; a
 * failure is retried.
 */
final class CreditCompletedWebReturn implements ShouldQueue
{
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(private readonly WebReturnCreditor $creditor) {}

    public function handle(WebReturnCompleted $event): void
    {
        $this->creditor->credit($event->returnId);
    }
}
