<?php

namespace App\Domains\Invoices\Listeners;

use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Webshop\Orders\WebOrderPaid;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A paid webshop order gets its invoice (ADR 0050). Queued, so the webhook of the payment provider answers at once;
 * a failure is retried.
 */
final class InvoicePaidWebOrder implements ShouldQueue
{
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(private readonly WebOrderInvoicer $invoicer) {}

    public function handle(WebOrderPaid $event): void
    {
        $this->invoicer->invoice($event->orderId);
    }
}
