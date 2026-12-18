<?php

namespace App\Domains\Invoices\Listeners;

use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Orderpick\OrderShipped;
use App\Domains\Orderpick\ShipmentCreated;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * An order on account is invoiced at shipping, per shipment and only for what was shipped (TAK-0045); an online paid
 * order already has its invoice from the payment, so nothing changes there. Queued and retried; running twice changes
 * nothing.
 */
final class InvoiceShippedWebOrder implements ShouldQueue
{
    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(private readonly WebOrderInvoicer $invoicer) {}

    public function handle(OrderShipped $event): void
    {
        $this->invoicer->invoice($event->orderId);
    }

    public function handleShipment(ShipmentCreated $event): void
    {
        $this->invoicer->invoice($event->orderId);
    }
}
