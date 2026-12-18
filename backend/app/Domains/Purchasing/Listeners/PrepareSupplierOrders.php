<?php

namespace App\Domains\Purchasing\Listeners;

use App\Domains\Purchasing\CustomerOrders\CustomerOrderSupply;
use App\Domains\Purchasing\PurchasingConflict;
use App\Domains\Webshop\Orders\WebOrderPlaced;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A new web order with articles the supplier delivers gets a concept purchase order per supplier (Melding: TAK-0022,
 * ADR 0128). Queued, so placing the order never waits for it or fails on it; a failure is retried.
 */
final class PrepareSupplierOrders implements ShouldQueue
{
    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(private readonly CustomerOrderSupply $supply) {}

    public function handle(WebOrderPlaced $event): void
    {
        try {
            $this->supply->generate($event->orderId, null);
        } catch (PurchasingConflict) {
            // The order is gone or cancelled in the meantime: nothing to prepare.
        }
    }
}
