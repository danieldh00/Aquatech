<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Audit\AuditLog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Online payment of webshop orders (ADR 0046). The outcome always comes from asking the provider: the webhook only
 * says "look again", the return of the browser proves nothing. Paid is set once, with one conditional update.
 */
final class OrderPayments
{
    /** Provider states from which a payment can still become paid. */
    public const array RUNNING = ['open', 'pending', 'authorized'];

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly OrderStock $stock,
        private readonly AuditLog $audit,
        private readonly ShopAddress $address,
        private readonly OrderConfirmations $confirmations,
        private readonly OrderReservations $reservations,
        private readonly LatePayments $latePayments,
    ) {}

    /**
     * Starts (or reuses) a payment and gives the address of the payment page.
     *
     * @throws OrderRefused
     */
    public function start(WebOrder $order): string
    {
        if ($order->payment_method !== WebOrder::ONLINE || $order->status !== WebOrder::NEW) {
            throw new OrderRefused(409, 'not_payable');
        }
        if ($order->pay_status === WebOrder::PAY_PAID) {
            throw new OrderRefused(409, 'already_paid');
        }
        $redirectUrl = $this->address->orderPage($order);
        $webhookUrl = $this->address->webhook($order);
        if (! $this->gateway->available() || $redirectUrl === null || $webhookUrl === null) {
            throw new OrderRefused(409, 'payment_unavailable');
        }

        $open = WebOrderPayment::query()
            ->select(WebOrderPayment::COLUMNS)
            ->where('web_order_id', $order->id)
            ->where('status', 'open')
            ->where('amount_cents', $order->total_incl_cents)
            ->whereNotNull('checkout_url')
            ->latest()
            ->first();
        if ($open !== null && $open->checkout_url !== null) {
            return $open->checkout_url;
        }

        // After an expired payment the stock was freed: hold it again before the provider is asked (ADR 0046). An
        // exception of the stock domain (not enough stock) undoes this, and then no payment exists anywhere.
        $reopened = DB::transaction(function () use ($order): bool {
            $reopened = DB::table('web_orders')
                ->where('id', $order->id)
                ->where('tenant_id', $order->tenant_id)
                ->where('status', WebOrder::NEW)
                ->where('pay_status', WebOrder::PAY_EXPIRED)
                ->update(['pay_status' => WebOrder::PAY_OPEN, 'reservation_released_at' => null, 'updated_at' => now()]);
            if ($reopened === 1) {
                $this->stock->reserve($order, OrderReservations::stockLines($order));
            }

            return $reopened === 1;
        });

        // The customer is at the payment page: the 30 minutes start again, and stock that was freed is held again.
        $this->reservations->holdForPayment($order);

        try {
            $payment = $this->gateway->create($order, $redirectUrl, $webhookUrl);
        } catch (PaymentProviderError $error) {
            Log::warning('Webshop payment could not start', ['order' => $order->number, 'error' => $error->getMessage()]);
            $this->undoReopen($order, $reopened);

            throw new OrderRefused(502, 'payment_provider_error');
        }
        if ($payment->checkoutUrl === null) {
            $this->undoReopen($order, $reopened);

            throw new OrderRefused(502, 'payment_provider_error');
        }

        DB::transaction(function () use ($order, $payment): void {
            // Cancelled while the provider was asked: do not store the payment. The visitor never got its page, so
            // nobody pays it and it expires unused at the provider.
            // Also when a parallel start gave the stock back after a provider error (undoReopen): then this order
            // holds no stock and must not become payable.
            $current = WebOrder::query()->whereKey($order->id)->lockForUpdate()->first(['status', 'pay_status']);
            if ($current === null || $current->status !== WebOrder::NEW || $current->pay_status === WebOrder::PAY_EXPIRED) {
                throw new OrderRefused(409, 'not_payable');
            }
            $row = new WebOrderPayment;
            $row->forceFill([
                'web_order_id' => $order->id,
                'provider_id' => $payment->id,
                'status' => $payment->status,
                'amount_cents' => $order->total_incl_cents,
                'checkout_url' => $payment->checkoutUrl,
            ])->save();
            DB::table('web_orders')
                ->where('id', $order->id)
                ->where('tenant_id', $order->tenant_id)
                ->where('status', WebOrder::NEW)
                ->where(fn (Builder $query) => $query->whereNull('pay_status')->orWhere('pay_status', WebOrder::PAY_FAILED))
                ->update(['pay_status' => WebOrder::PAY_OPEN, 'updated_at' => now()]);
        });

        return $payment->checkoutUrl;
    }

    /**
     * The provider gave no payment after the stock of an expired order was held again: free it and go back to
     * expired, so a visitor who gives up never keeps stock from others. Only when nothing else changed meanwhile.
     */
    private function undoReopen(WebOrder $order, bool $reopened): void
    {
        if (! $reopened) {
            return;
        }
        DB::transaction(function () use ($order): void {
            WebOrder::query()->whereKey($order->id)->lockForUpdate()->value('id');
            if ($this->running($order)) {
                return;
            }
            $changed = DB::table('web_orders')
                ->where('id', $order->id)
                ->where('tenant_id', $order->tenant_id)
                ->where('status', WebOrder::NEW)
                ->where('pay_status', WebOrder::PAY_OPEN)
                ->update(['pay_status' => WebOrder::PAY_EXPIRED, 'updated_at' => now()]);
            if ($changed === 1) {
                $this->stock->release($order);
            }
        });
    }

    /**
     * True when the provider may still turn a payment of this order into paid (open, pending or authorized).
     */
    public function running(WebOrder $order): bool
    {
        return WebOrderPayment::query()->where('web_order_id', $order->id)->whereIn('status', self::RUNNING)->exists();
    }

    /**
     * Asks the provider about the payments of an order (all, or the one named) and applies the outcome.
     * Gives the pay status after the sync.
     */
    public function sync(WebOrder $order, ?string $providerId = null): ?string
    {
        $query = WebOrderPayment::query()->select(WebOrderPayment::COLUMNS)->where('web_order_id', $order->id);
        if ($providerId !== null) {
            $query->where('provider_id', $providerId);
        }
        $rows = $query->latest()->limit(5)->get();

        foreach ($rows as $row) {
            try {
                $payment = $this->gateway->fetch($row->provider_id);
            } catch (PaymentProviderError $error) {
                Log::warning('Webshop payment could not be checked', ['order' => $order->number, 'error' => $error->getMessage()]);

                continue;
            }
            if ($payment === null) {
                continue;
            }
            // A payment of another order or with another amount never counts.
            if ($payment->orderId !== $order->id || $payment->amountCents !== $row->amount_cents) {
                Log::warning('Webshop payment does not match its order', ['order' => $order->number, 'payment' => $row->provider_id]);

                continue;
            }
            // One conditional update claims the change: of two syncs at once only one sees the payment turn paid, so a
            // late or double payment is refunded once.
            $turned = false;
            if ($payment->status !== $row->status) {
                $turned = DB::table('web_order_payments')
                    ->where('id', $row->id)->where('tenant_id', $order->tenant_id)->where('status', $row->status)
                    ->update(['status' => $payment->status, 'updated_at' => now()]) === 1;
            }
            $this->apply($order, $payment, $row->amount_cents, $turned);
        }

        $status = WebOrder::query()->whereKey($order->id)->value('pay_status');

        return is_string($status) ? $status : null;
    }

    private function apply(WebOrder $order, ProviderPayment $payment, int $amountCents, bool $turned): void
    {
        if ($payment->status === 'paid' && $amountCents === $order->total_incl_cents) {
            $changed = DB::table('web_orders')
                ->where('id', $order->id)
                ->where('tenant_id', $order->tenant_id)
                ->where('status', '!=', WebOrder::CANCELLED)
                ->where(fn (Builder $query) => $query->whereNull('pay_status')->orWhere('pay_status', '!=', WebOrder::PAY_PAID))
                ->update(['pay_status' => WebOrder::PAY_PAID, 'paid_at' => now(), 'updated_at' => now()]);
            if ($changed === 1) {
                $this->audit->record('webshop_order_paid', null, ['order' => $order->number]);
                $this->reservations->holdAfterPayment($order);
                DB::afterCommit(fn () => WebOrderPaid::dispatch($order->id));
                // After the commit, so the mail can never undo the paid state Mollie already confirmed.
                DB::afterCommit(fn () => $this->confirmations->send($order->id, true));
            }
            // A payment that must not count goes back at once, and the customer hears so (LatePayments): paid after the
            // order was cancelled, or a second payment of an order that is already paid. Only when this call saw it turn paid.
            if ($changed === 0 && $turned) {
                if (WebOrder::query()->whereKey($order->id)->where('status', WebOrder::CANCELLED)->exists()) {
                    $this->latePayments->handle($order, $payment->id, $amountCents, 'geannuleerd');
                } elseif (WebOrder::query()->whereKey($order->id)->where('pay_status', WebOrder::PAY_PAID)->exists()) {
                    $this->latePayments->handle($order, $payment->id, $amountCents, 'dubbel');
                }
            }

            return;
        }

        $failed = match ($payment->status) {
            'canceled', 'failed' => WebOrder::PAY_FAILED,
            'expired' => WebOrder::PAY_EXPIRED,
            default => null,
        };
        if ($failed === null) {
            return;
        }
        // Another attempt may still be running: then the order stays open.
        if ($this->running($order)) {
            return;
        }
        $changed = DB::table('web_orders')
            ->where('id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->where('status', WebOrder::NEW)
            ->where('pay_status', WebOrder::PAY_OPEN)
            ->update(['pay_status' => $failed, 'updated_at' => now()]);
        if ($changed === 1 && $failed === WebOrder::PAY_EXPIRED) {
            $this->stock->release($order);
        }
    }
}
