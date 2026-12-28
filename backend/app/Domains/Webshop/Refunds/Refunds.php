<?php

namespace App\Domains\Webshop\Refunds;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPayment;
use App\Domains\Webshop\Returns\ReturnRefused;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Refunds of online paid webshop orders (ADR 0058). Asking writes a row first and sends it to the provider afterwards
 * (queue job, after the commit): the app container has no way out, and a crash in between never loses a refund. The
 * outcome always comes from the provider; refunded is set once.
 */
final class Refunds
{
    public function __construct(private readonly RefundGateway $gateway, private readonly AuditLog $audit) {}

    /**
     * What can still go back per paid payment: amount paid minus every refund that is not failed.
     *
     * @return array<string, int> provider payment id => cents
     */
    public function remaining(WebOrder $order): array
    {
        $remaining = [];
        foreach (WebOrderPayment::query()->select(['provider_id', 'amount_cents'])->where('web_order_id', $order->id)->where('status', 'paid')->get() as $payment) {
            $remaining[$payment->provider_id] = ($remaining[$payment->provider_id] ?? 0) + $payment->amount_cents;
        }
        if ($remaining === []) {
            return [];
        }
        $held = WebOrderRefund::query()->where('web_order_id', $order->id)->whereIn('status', WebOrderRefund::HOLDING)
            ->groupBy('provider_payment_id')->select('provider_payment_id')->selectRaw('sum(amount_cents) as cents')->toBase()->get();
        foreach ($held as $row) {
            /** @var object{provider_payment_id: string, cents: int|string} $row */
            if (isset($remaining[$row->provider_payment_id])) {
                $remaining[$row->provider_payment_id] -= (int) $row->cents;
            }
        }

        return array_map(static fn (int $cents): int => max(0, $cents), $remaining);
    }

    /** The most that one refund can be now (a refund belongs to one payment). */
    public function refundable(WebOrder $order): int
    {
        return max([0, ...array_values($this->remaining($order))]);
    }

    /**
     * Writes a refund for an order and queues it for the provider. Call inside or outside a transaction; the order is
     * locked so two refunds never both take the same money.
     *
     * @param  string|null  $paymentId  the payment that must go back; null = the one with the most left
     * @param  'dubbel'|'geannuleerd'|'bedrag'|null  $uncounted  why the payment never counted for the order (LatePayments)
     *
     * @throws ReturnRefused
     */
    public function request(WebOrder $order, int $amountCents, ?string $returnId, string $note, ?User $actor, ?string $paymentId = null, ?string $uncounted = null): WebOrderRefund
    {
        if ($amountCents < 1) {
            throw new ReturnRefused(422, 'refund_amount_invalid');
        }
        $refund = DB::transaction(function () use ($order, $amountCents, $returnId, $note, $actor, $paymentId, $uncounted): WebOrderRefund {
            WebOrder::query()->whereKey($order->id)->lockForUpdate()->value('id');
            $remaining = $this->remaining($order);
            if ($paymentId !== null) {
                $remaining = array_intersect_key($remaining, [$paymentId => true]);
            }
            if ($remaining === []) {
                throw new ReturnRefused(409, 'not_paid_online');
            }
            arsort($remaining);
            $paymentId = (string) array_key_first($remaining);
            if ($amountCents > $remaining[$paymentId]) {
                throw new ReturnRefused(409, 'refund_too_high', ['refundable_cents' => $remaining[$paymentId]]);
            }
            $refund = new WebOrderRefund;
            $refund->forceFill([
                'web_order_id' => $order->id,
                'web_return_id' => $returnId,
                'uncounted_reason' => $uncounted,
                'provider_payment_id' => $paymentId,
                'amount_cents' => $amountCents,
                'status' => WebOrderRefund::REQUESTED,
                'note' => mb_substr($note, 0, 200),
                'requested_by' => $actor?->id,
            ])->save();
            $this->audit->record('webshop.refund_requested', $actor?->id, ['order' => $order->number, 'amount_cents' => $amountCents]);
            $refundId = $refund->id;
            DB::afterCommit(fn () => ProcessRefund::dispatch($refundId));

            return $refund;
        });

        return $refund->refresh();
    }

    /**
     * Sends one written refund to the provider, or finds the one an earlier attempt made. Safe to run twice: only a
     * row that is still asked is sent, and the provider knows the row by its reference.
     */
    public function send(string $refundId): void
    {
        $refund = WebOrderRefund::query()->select(['id', 'tenant_id', ...WebOrderRefund::COLUMNS])->find($refundId);
        if ($refund === null || $refund->status !== WebOrderRefund::REQUESTED) {
            return;
        }
        if (! $this->gateway->available()) {
            $refund->forceFill(['error' => __('retouren.payment_unavailable')])->save();

            return;
        }
        $number = self::orderNumber($refund->web_order_id);
        try {
            $made = $this->gateway->find($refund->provider_payment_id, $refund->id)
                ?? $this->gateway->create($refund->provider_payment_id, $refund->amount_cents, 'Terugbetaling bestelling '.$number, $refund->id);
        } catch (RefundError $error) {
            $attempts = $refund->attempts + 1;
            $failed = $error->permanent;
            if (! $failed && $attempts >= WebOrderRefund::MAX_ATTEMPTS) {
                // The last attempt may have timed out after the provider took it. Failed frees the amount for a new refund, so
                // it is failed only when the provider says it does not have it; without an answer the next round asks again.
                try {
                    $made = $this->gateway->find($refund->provider_payment_id, $refund->id);
                    if ($made !== null) {
                        $this->apply($refund, $made, WebOrderRefund::REQUESTED);

                        return;
                    }
                    $failed = true;
                } catch (RefundError $lookup) {
                    $failed = $lookup->permanent;
                }
            }
            Log::warning('Webshop refund not sent', ['refund' => $refund->id, 'attempt' => $attempts, 'permanent' => $error->permanent]);
            DB::table('web_order_refunds')->where('id', $refund->id)->where('tenant_id', $refund->tenant_id)->where('status', WebOrderRefund::REQUESTED)
                ->update(['attempts' => $attempts, 'error' => mb_substr($error->getMessage(), 0, 200), 'status' => $failed ? WebOrderRefund::FAILED : WebOrderRefund::REQUESTED, 'updated_at' => now()]);
            if ($failed) {
                $this->audit->record('webshop.refund_failed', null, ['refund' => $refund->id, 'order' => $number]);
            }

            return;
        }
        $this->apply($refund, $made, WebOrderRefund::REQUESTED);
    }

    /**
     * Asks the provider about refunds that are on their way and applies the outcome; sends refunds still asked.
     * The scheduler runs this; gives the number of refunds it looked at.
     */
    public function reconcile(int $limit = 100): int
    {
        $looked = 0;
        foreach (WebOrderRefund::query()->select(['id', 'tenant_id', ...WebOrderRefund::COLUMNS])->whereIn('status', [WebOrderRefund::REQUESTED, WebOrderRefund::PROCESSING])
            ->where('updated_at', '<', now()->subMinutes(5))->orderBy('updated_at')->limit($limit)->get() as $refund) {
            $looked++;
            if ($refund->status === WebOrderRefund::REQUESTED) {
                $this->send($refund->id);

                continue;
            }
            try {
                $found = $this->gateway->find($refund->provider_payment_id, $refund->id);
            } catch (RefundError) {
                continue;
            }
            if ($found !== null) {
                $this->apply($refund, $found, WebOrderRefund::PROCESSING);
            }
            // Still on its way: touch it, so the next round first looks at others.
            DB::table('web_order_refunds')->where('id', $refund->id)->where('tenant_id', $refund->tenant_id)->where('status', WebOrderRefund::PROCESSING)->update(['updated_at' => now()]);
        }

        return $looked;
    }

    private function apply(WebOrderRefund $refund, ProviderRefund $made, string $from): void
    {
        $status = $made->rowStatus();
        $changed = DB::table('web_order_refunds')->where('id', $refund->id)->where('tenant_id', $refund->tenant_id)->where('status', $from)
            ->update(['provider_refund_id' => mb_substr($made->id, 0, 40), 'status' => $status, 'error' => null, 'updated_at' => now()]);
        if ($changed !== 1 || $status === WebOrderRefund::PROCESSING) {
            return;
        }
        $number = self::orderNumber($refund->web_order_id);
        if ($status === WebOrderRefund::FAILED) {
            $this->audit->record('webshop.refund_failed', null, ['refund' => $refund->id, 'order' => $number]);

            return;
        }
        $this->audit->record('webshop.refunded', null, ['order' => $number, 'amount_cents' => $refund->amount_cents]);
        WebOrderRefunded::dispatch($refund->id, $refund->web_order_id, $refund->web_return_id, $refund->amount_cents);
    }

    private static function orderNumber(string $orderId): string
    {
        $number = WebOrder::query()->whereKey($orderId)->value('number');

        return is_string($number) ? $number : '';
    }

    /**
     * The refunds of an order, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function ofOrder(string $orderId): array
    {
        return array_values(WebOrderRefund::query()->select(WebOrderRefund::COLUMNS)->where('web_order_id', $orderId)->orderBy('created_at')->get()
            ->map(fn (WebOrderRefund $refund): array => $refund->data())->all());
    }
}
