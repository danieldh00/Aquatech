<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Audit\AuditLog;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Online orders that were never paid lapse (ADR 0046, hourly from the scheduler): after HOLD_HOURS the provider is
 * asked once more, and an order that is still unpaid and has no payment running is cancelled and frees its stock.
 * Also cleans up an order that holds stock without any payment row (a database failure after the provider was asked).
 */
final class UnpaidOrders
{
    /** Hours an unpaid online order keeps its stock, as `holdHours` in the old shop. */
    public const int HOLD_HOURS = 24;

    private const int BATCH = 100;

    public function __construct(
        private readonly OrderPayments $payments,
        private readonly OrderCancellation $cancellation,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @return int the number of orders cancelled
     */
    public function expire(): int
    {
        $cancelled = 0;
        $skip = [];
        while (true) {
            $orders = WebOrder::query()->select(['id', 'tenant_id', 'number', 'status', 'payment_method', 'pay_status'])
                ->where('status', WebOrder::NEW)
                ->where('payment_method', WebOrder::ONLINE)
                ->where(fn ($query) => $query->whereNull('pay_status')->orWhere('pay_status', '!=', WebOrder::PAY_PAID))
                ->where('created_at', '<', now()->subHours(self::HOLD_HOURS))
                ->whereNotIn('id', $skip)
                ->orderBy('created_at')->limit(self::BATCH)->get();
            if ($orders->isEmpty()) {
                return $cancelled;
            }
            foreach ($orders as $order) {
                // Whatever happens, this round looks at an order once.
                $skip[] = $order->id;
                try {
                    if ($this->lapse($order)) {
                        $cancelled++;
                    }
                } catch (Throwable $error) {
                    Log::warning('Unpaid webshop order not lapsed', ['order' => $order->number, 'error' => $error::class]);
                }
            }
        }
    }

    private function lapse(WebOrder $listed): bool
    {
        // The whole order: syncing a payment compares its amount with the order total, a partial row would miss it.
        $order = WebOrder::query()->find($listed->id);
        if ($order === null) {
            return false;
        }
        if ($this->payments->running($order)) {
            $status = $this->payments->sync($order);
            if ($status === WebOrder::PAY_PAID) {
                return false;
            }
        }
        // A payment that is still running after the sync makes cancel() answer `running`: the order stays.
        if ($this->cancellation->cancel($order) !== 'cancelled') {
            return false;
        }
        $this->audit->record('webshop.order_lapsed', null, ['order' => $order->number]);

        return true;
    }
}
