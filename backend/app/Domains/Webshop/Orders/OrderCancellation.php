<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Webshop\Refunds\PaidBack;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cancelling a new order that is unpaid or paid back and freeing its stock (ADR 0046): by staff, and by the hourly round for online orders
 * that were never paid. Locked and conditional, so a double click never cancels twice, a payment that starts at the
 * same moment is either stored before (then: running) or not stored at all, and stock that an expired payment already
 * freed is not freed again. Once a part of the order was shipped it is not cancelled any more: what was delivered must stay
 * returnable, creditable and in the sales figures (Melding: TAK-0387). An order from a quote that was paid by the deposit alone can be cancelled too: its invoice of
 * zero is credited, so the deposit is free again, and so is the unpaid invoice of what was added later. Once that one is
 * paid, it has to be credited and paid back first (Melding: TAK-0449). An order paid online can be cancelled once the whole
 * payment went back (Melding: TAK-0529).
 */
final class OrderCancellation
{
    public function __construct(private readonly OrderStock $stock, private readonly OrderPayments $payments, private readonly WebOrderInvoicer $invoicer) {}

    /**
     * @return string `cancelled`, `running` (a payment can still become paid), `addition_paid` (money came in for what was added later) or `refused` (not new, paid, or partly shipped)
     */
    public function cancel(WebOrder $order, ?User $actor = null): string
    {
        $outcome = DB::transaction(function () use ($order, $actor): string {
            $current = WebOrder::query()->select(['tenant_id', ...WebOrder::COLUMNS])->whereKey($order->id)->lockForUpdate()->first();
            // First: nothing may change when the answer is `running`.
            if ($this->payments->running($order)) {
                return 'running';
            }
            // Goods of it are gone already. Shipping locks the order too.
            if ($current !== null && DB::table('web_order_shipments')->where('tenant_id', $current->tenant_id)->where('web_order_id', $current->id)->exists()) {
                return 'refused';
            }
            if ($current !== null && $current->status === WebOrder::NEW && $this->payments->coveredByDeposit($current)) {
                $this->invoicer->lockInvoices($current->id);
                if ($this->invoicer->paidSupplement($current->id) !== null) {
                    return 'addition_paid';
                }
                $this->invoicer->withdrawCovered($current->id, $actor);
                // Nothing was paid for this order: without a payment date no invoice is made for it any more.
                $current->forceFill(['pay_status' => WebOrder::PAY_OPEN, 'paid_at' => null])->save();
            } elseif ($current !== null && $current->status === WebOrder::NEW && $current->pay_status === WebOrder::PAY_PAID && PaidBack::state($current->id) === 'terugbetaald') {
                // The customer has the money back: the invoice is credited (unless that was done already) and the order ends here.
                $this->invoicer->lockInvoices($current->id);
                if ($this->invoicer->paidSupplement($current->id) !== null) {
                    return 'addition_paid';
                }
                $this->invoicer->withdrawCovered($current->id, $actor);
                $current->forceFill(['status' => WebOrder::CANCELLED, 'cancelled_at' => now()])->save();
                $this->stock->release($order);
                $this->stock->returnFractions($order);

                return 'cancelled';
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
        if ($outcome === 'cancelled' && $order->quote_id !== null) {
            $this->payments->settleQuote($order->quote_id);
        }

        return $outcome;
    }
}
