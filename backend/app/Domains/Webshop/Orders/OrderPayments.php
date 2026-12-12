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
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly OrderStock $stock,
        private readonly AuditLog $audit,
    ) {}

    /**
     * Starts (or reuses) a payment and gives the address of the payment page.
     *
     * @throws OrderRefused
     */
    public function start(WebOrder $order, string $redirectUrl): string
    {
        if ($order->payment_method !== WebOrder::ONLINE || $order->status !== WebOrder::NEW) {
            throw new OrderRefused(409, 'not_payable');
        }
        if ($order->pay_status === WebOrder::PAY_PAID) {
            throw new OrderRefused(409, 'already_paid');
        }
        if (! $this->gateway->available()) {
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

        try {
            $payment = $this->gateway->create($order, $redirectUrl, route('webshop.payments.webhook', ['order' => $order->id]));
        } catch (PaymentProviderError $error) {
            Log::warning('Webshop payment could not start', ['order' => $order->number, 'error' => $error->getMessage()]);

            throw new OrderRefused(502, 'payment_provider_error');
        }
        if ($payment->checkoutUrl === null) {
            throw new OrderRefused(502, 'payment_provider_error');
        }

        $row = new WebOrderPayment;
        $row->forceFill([
            'web_order_id' => $order->id,
            'provider_id' => $payment->id,
            'status' => $payment->status,
            'amount_cents' => $order->total_incl_cents,
            'checkout_url' => $payment->checkoutUrl,
        ])->save();
        if ($order->pay_status !== WebOrder::PAY_OPEN) {
            $order->forceFill(['pay_status' => WebOrder::PAY_OPEN])->save();
        }

        return $payment->checkoutUrl;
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
            if ($payment->status !== $row->status) {
                $row->forceFill(['status' => $payment->status])->save();
            }
            $this->apply($order, $payment, $row->amount_cents);
        }

        $status = WebOrder::query()->whereKey($order->id)->value('pay_status');

        return is_string($status) ? $status : null;
    }

    private function apply(WebOrder $order, ProviderPayment $payment, int $amountCents): void
    {
        if ($payment->status === 'paid' && $amountCents === $order->total_incl_cents) {
            $changed = DB::table('web_orders')
                ->where('id', $order->id)
                ->where('tenant_id', $order->tenant_id)
                ->where(fn (Builder $query) => $query->whereNull('pay_status')->orWhere('pay_status', '!=', WebOrder::PAY_PAID))
                ->update(['pay_status' => WebOrder::PAY_PAID, 'paid_at' => now(), 'updated_at' => now()]);
            if ($changed === 1) {
                $this->audit->record('webshop_order_paid', null, ['order' => $order->number]);
                DB::afterCommit(fn () => WebOrderPaid::dispatch($order->id));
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
        $running = WebOrderPayment::query()->where('web_order_id', $order->id)->whereIn('status', ['open', 'pending', 'authorized'])->exists();
        if ($running) {
            return;
        }
        $changed = DB::table('web_orders')
            ->where('id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->where('pay_status', WebOrder::PAY_OPEN)
            ->update(['pay_status' => $failed, 'updated_at' => now()]);
        if ($changed === 1 && $failed === WebOrder::PAY_EXPIRED) {
            $this->stock->release($order);
        }
    }
}
