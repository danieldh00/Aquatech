<?php

namespace App\Domains\Invoices\Listeners;

use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Webshop\Orders\WebOrderSupplemented;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A paid webshop order that got extra lines gets an additional invoice for the difference (TAK-0041). Queued and
 * retried like the invoice of a paid order; running twice makes no second invoice.
 */
final class InvoiceSupplementedWebOrder implements ShouldQueue
{
    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(private readonly WebOrderInvoicer $invoicer) {}

    public function handle(WebOrderSupplemented $event): void
    {
        $this->invoicer->supplement($event->orderId, $event->changeId);
    }
}
