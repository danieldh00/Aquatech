<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Refunds\WebOrderRefund;
use App\Models\User;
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
        private readonly OrderAmountDue $amountDue,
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
        if ($this->amountDue->depositOpen($order)) {
            throw new OrderRefused(409, 'deposit_open');
        }
        // The order row first, then the deposit of the quote: the same order as every other path, so they never deadlock.
        $due = DB::transaction(function () use ($order): int {
            $current = $this->locked($order);
            if ($current?->pay_status === WebOrder::PAY_PAID) {
                throw new OrderRefused(409, 'already_paid');
            }
            if ($current === null || $current->status !== WebOrder::NEW) {
                throw new OrderRefused(409, 'not_payable');
            }

            return $this->amountDue->claim($current);
        });
        if ($due <= 0) {
            throw new OrderRefused(409, 'not_payable');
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
            ->where('amount_cents', $due)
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
            // The provider asks what is due: for an order from a quote its deposit comes off.
            $payment = $this->gateway->create((clone $order)->forceFill(['total_incl_cents' => $due]), $redirectUrl, $webhookUrl);
        } catch (PaymentProviderError $error) {
            Log::warning('Webshop payment could not start', ['order' => $order->number, 'error' => $error->getMessage()]);
            $this->undoReopen($order, $reopened);

            throw new OrderRefused(502, 'payment_provider_error');
        }
        if ($payment->checkoutUrl === null) {
            $this->undoReopen($order, $reopened);

            throw new OrderRefused(502, 'payment_provider_error');
        }

        DB::transaction(function () use ($order, $payment, $due): void {
            // Cancelled while the provider was asked: do not store the payment. The visitor never got its page, so
            // nobody pays it and it expires unused at the provider.
            // Also when a parallel start gave the stock back after a provider error (undoReopen): then this order
            // holds no stock and must not become payable.
            $current = WebOrder::query()->whereKey($order->id)->lockForUpdate()->first(['status', 'pay_status']);
            if ($current?->pay_status === WebOrder::PAY_PAID) {
                throw new OrderRefused(409, 'already_paid');
            }
            if ($current === null || $current->status !== WebOrder::NEW || $current->pay_status === WebOrder::PAY_EXPIRED) {
                throw new OrderRefused(409, 'not_payable');
            }
            $row = new WebOrderPayment;
            $row->forceFill([
                'web_order_id' => $order->id,
                'provider_id' => $payment->id,
                'status' => $payment->status,
                'amount_cents' => $due,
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
        $this->check($order, $providerId);
        $status = WebOrder::query()->whereKey($order->id)->value('pay_status');

        return is_string($status) ? $status : null;
    }

    /**
     * As sync(), but says whether the provider answered: false means "ask again later" (the webhook then gives an error,
     * so the provider calls again).
     */
    public function check(WebOrder $order, ?string $providerId = null): bool
    {
        $answered = true;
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
                $answered = false;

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
            // The order is locked before the payment row changes, and both change in one transaction with what follows from
            // it (paid, or a refund). So two syncs at once run one after the other, and a crash halfway leaves the row as it
            // was: the next sync does the whole step again (Melding: TAK-0387).
            DB::transaction(function () use ($order, $row, $payment): void {
                $current = $this->locked($order);
                if ($current === null) {
                    return;
                }
                $turned = $payment->status !== $row->status && DB::table('web_order_payments')
                    ->where('id', $row->id)->where('tenant_id', $order->tenant_id)->where('status', $row->status)
                    ->update(['status' => $payment->status, 'updated_at' => now()]) === 1;
                $this->apply($current, $payment, $row->amount_cents, $turned);
            });
        }

        return $answered;
    }

    /**
     * Staff saw the bank payment of a prepaid order (Melding: TAK-0371): the order is paid now, with the same consequences
     * as an online payment. A running online payment is looked up first; when that one is paid after all it goes back
     * (LatePayments).
     *
     * @param  int  $dueCents  the amount the employee saw as due; when it changed meanwhile nothing is registered
     *
     * @throws OrderRefused
     */
    public function registerBankPayment(WebOrder $order, User $actor, int $dueCents): void
    {
        if (! $order->isPrepaidSale() || $order->status !== WebOrder::NEW) {
            throw new OrderRefused(409, 'not_registrable');
        }
        if ($order->pay_status !== WebOrder::PAY_PAID && $this->running($order)) {
            $order->pay_status = $this->sync($order);
        }
        if ($order->pay_status === WebOrder::PAY_PAID) {
            throw new OrderRefused(409, 'already_paid');
        }
        if ($this->amountDue->depositOpen($order)) {
            throw new OrderRefused(409, 'deposit_open');
        }
        DB::transaction(function () use ($order, $actor, $dueCents): void {
            $current = $this->locked($order);
            // The provider was asked in between: a work order may have taken the order over (Melding: TAK-0444).
            if ($current !== null && $current->status !== WebOrder::NEW) {
                throw new OrderRefused(409, 'not_registrable');
            }
            if ($current === null || $this->amountDue->claim($current) !== $dueCents) {
                throw new OrderRefused(409, 'amount_changed');
            }
            if (! $this->markPaid($current, $actor)) {
                throw new OrderRefused(409, 'already_paid');
            }
        });
    }

    /**
     * An order from a quote that the paid deposit covers completely has nothing left to pay: it counts as paid at once.
     * Called when the order is made and when the deposit is paid; anything else stays as it is. No payment mail follows.
     */
    public function settleCovered(WebOrder $order): void
    {
        DB::transaction(function () use ($order): void {
            $current = $this->locked($order);
            if ($current === null || ! $current->isPrepaidSale() || $current->status !== WebOrder::NEW || $current->pay_status === WebOrder::PAY_PAID
                || $this->amountDue->claim($current) > 0 || $this->amountDue->depositOpen($current)) {
                return;
            }
            $this->markPaid($current, null, confirm: false);
        });
    }

    /**
     * Settles every order of a quote that its deposit covers: after the deposit is paid, or when a cancelled order gave
     * its part free.
     */
    public function settleQuote(string $quoteId): void
    {
        $orders = WebOrder::query()->select(['tenant_id', ...WebOrder::COLUMNS])->where('quote_id', $quoteId)
            ->where('payment_method', WebOrder::ONLINE)->where('status', WebOrder::NEW)->whereNull('paid_at')->orderBy('created_at')->orderBy('id')->get();
        foreach ($orders as $order) {
            $this->settleCovered($order);
        }
    }

    /**
     * Whether a paid order was paid by the deposit of its quote alone: no money came in for the order itself. What was
     * added to it later has an invoice of its own and does not change that (Melding: TAK-0449).
     */
    public function coveredByDeposit(WebOrder $order): bool
    {
        return $order->isPrepaidSale() && $order->quote_id !== null && $order->pay_status === WebOrder::PAY_PAID
            && $this->amountDue->cents($order) - $this->amountDue->addedAfterPayment($order) <= 0
            && ! WebOrderPayment::query()->where('web_order_id', $order->id)->where('status', 'paid')->exists();
    }

    /** The order as it is now, locked until the commit. */
    private function locked(WebOrder $order): ?WebOrder
    {
        return WebOrder::query()->select(['tenant_id', ...WebOrder::COLUMNS])->whereKey($order->id)->lockForUpdate()->first();
    }

    /**
     * Sets the order paid once, with one conditional update; the stock, the invoice and the confirmation follow.
     *
     * @param  User|null  $registeredBy  the employee who registered a bank payment; null for an online payment
     * @param  bool  $confirm  mail the customer that the payment came in
     */
    private function markPaid(WebOrder $order, ?User $registeredBy, bool $confirm = true): bool
    {
        $changed = DB::table('web_orders')
            ->where('id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->where('status', '!=', WebOrder::CANCELLED)
            ->where(fn (Builder $query) => $query->whereNull('pay_status')->orWhere('pay_status', '!=', WebOrder::PAY_PAID))
            ->update(['pay_status' => WebOrder::PAY_PAID, 'paid_at' => now(), 'payment_registered_by' => $registeredBy?->id, 'updated_at' => now()]);
        if ($changed !== 1) {
            return false;
        }
        $this->audit->record($registeredBy === null ? 'webshop_order_paid' : 'webshop_order_payment_registered', $registeredBy?->id, ['order' => $order->number]);
        $this->reservations->holdAfterPayment($order);
        DB::afterCommit(fn () => WebOrderPaid::dispatch($order->id));
        // After the commit, so the mail can never undo the paid state that was confirmed.
        if ($confirm) {
            DB::afterCommit(fn () => $this->confirmations->send($order->id, true));
        }

        return true;
    }

    /**
     * What a payment status means for its order. Call inside a transaction with the order locked.
     *
     * @param  bool  $turned  this call saw the payment change; a payment that must not count is refunded only then
     */
    private function apply(WebOrder $order, ProviderPayment $payment, int $amountCents, bool $turned): void
    {
        if ($payment->status === 'paid') {
            $refuse = $this->settle($order, $payment->id, $amountCents);
            // A payment that must not count goes back at once, and the customer hears so (LatePayments).
            if ($refuse !== null && $turned) {
                $this->latePayments->handle($order, $payment->id, $amountCents, $refuse);
            }

            return;
        }

        $failed = match ($payment->status) {
            'canceled', 'failed' => WebOrder::PAY_FAILED,
            // A prepaid sales order waits on for its money, so it keeps its stock.
            'expired' => $order->isPrepaidSale() ? WebOrder::PAY_FAILED : WebOrder::PAY_EXPIRED,
            default => null,
        };
        // Another attempt may still be running: then the order stays open.
        if ($failed === null || $this->running($order)) {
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

    /**
     * Lets a paid payment pay the order, or gives the reason why it must not count. The amount must be what is due now: the
     * order, or the deposit that comes off it, may have changed since the payment page was opened.
     *
     * @return 'dubbel'|'geannuleerd'|'bedrag'|null
     */
    private function settle(WebOrder $order, string $paymentId, int $amountCents): ?string
    {
        if ($order->status === WebOrder::CANCELLED) {
            return LatePayments::CANCELLED;
        }
        if ($order->pay_status === WebOrder::PAY_PAID) {
            return LatePayments::DOUBLE;
        }
        // Its money went back (or is on its way): it never counts any more, also when the amount fits again later.
        if (WebOrderRefund::query()->where('web_order_id', $order->id)->where('provider_payment_id', $paymentId)->whereIn('status', WebOrderRefund::HOLDING)->exists()) {
            return null;
        }

        return $this->amountDue->settles($order, $amountCents) && $this->markPaid($order, null) ? null : LatePayments::AMOUNT;
    }
}
