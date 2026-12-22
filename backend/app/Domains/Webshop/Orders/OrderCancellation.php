<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cancelling a new, unpaid order and freeing its stock (ADR 0046): by staff, and by the hourly round for online orders
 * that were never paid. Locked and conditional, so a double click never cancels twice, a payment that starts at the
 * same moment is either stored before (then: running) or not stored at all, and stock that an expired payment already
 * freed is not freed again.
 */
final class OrderCancellation
{
    public function __construct(private readonly OrderStock $stock, private readonly OrderPayments $payments) {}

    /**
     * @return string `cancelled`, `running` (a payment can still become paid) or `refused` (not new or paid)
     */
    public function cancel(WebOrder $order): string
    {
        return DB::transaction(function () use ($order): string {
            WebOrder::query()->whereKey($order->id)->lockForUpdate()->value('id');
            if ($this->payments->running($order)) {
                return 'running';
            }
            $update = fn () => DB::table('web_orders')
                ->where('id', $order->id)
                ->where('tenant_id', $order->tenant_id)
                ->where('status', WebOrder::NEW);
            // Still holding stock: cancel and free it.
            $holding = $update()
                ->where(fn (Builder $query) => $query->whereNull('pay_status')->orWhereIn('pay_status', [WebOrder::PAY_OPEN, WebOrder::PAY_FAILED]))
                ->update(['status' => WebOrder::CANCELLED, 'cancelled_at' => now(), 'updated_at' => now()]);
            if ($holding === 1) {
                $this->stock->release($order);
                $this->stock->returnFractions($order);

                return 'cancelled';
            }
            // The expired payment already freed the stock.
            $expired = $update()
                ->where('pay_status', WebOrder::PAY_EXPIRED)
                ->update(['status' => WebOrder::CANCELLED, 'cancelled_at' => now(), 'updated_at' => now()]);

            return $expired === 1 ? 'cancelled' : 'refused';
        });
    }
}
