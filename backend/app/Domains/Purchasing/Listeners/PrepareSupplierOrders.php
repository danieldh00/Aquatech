<?php

namespace App\Domains\Purchasing\Listeners;

use App\Domains\Purchasing\CustomerOrders\CustomerOrderSupply;
use App\Domains\Purchasing\PurchasingConflict;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Domains\Webshop\Orders\WebOrderPlaced;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A new web order with articles the supplier delivers gets a concept purchase order per supplier (Melding: TAK-0022,
 * ADR 0128). A shop order by bank transfer gets them once it is paid (Melding: TAK-0660). Queued, so
 * placing the order never waits for it or fails on it; a failure is retried.
 */
final class PrepareSupplierOrders implements ShouldQueue
{
    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(private readonly CustomerOrderSupply $supply) {}

    public function handle(WebOrderPlaced|WebOrderPaid $event): void
    {
        $order = WebOrder::query()->select(['id', 'bank_transfer', 'pay_status'])->find($event->orderId);
        $transfer = $order !== null && $order->bank_transfer;
        if ($event instanceof WebOrderPaid ? ! $transfer : $transfer && $order->pay_status !== WebOrder::PAY_PAID) {
            return;
        }
        try {
            $this->supply->generate($event->orderId, null);
        } catch (PurchasingConflict) {
            // The order is gone or cancelled in the meantime: nothing to prepare.
        }
    }
}
