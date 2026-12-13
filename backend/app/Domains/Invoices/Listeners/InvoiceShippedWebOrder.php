<?php

namespace App\Domains\Invoices\Listeners;

use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Orderpick\OrderShipped;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A webshop order that is completely shipped gets its invoice when it has none yet: an order on account is invoiced
 * at shipping (an online paid order already has its invoice from the payment, so nothing changes there). Queued and
 * retried; running twice changes nothing.
 */
final class InvoiceShippedWebOrder implements ShouldQueue
{
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(private readonly WebOrderInvoicer $invoicer) {}

    public function handle(OrderShipped $event): void
    {
        $this->invoicer->invoice($event->orderId);
    }
}
