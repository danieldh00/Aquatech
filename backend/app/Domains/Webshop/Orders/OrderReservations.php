<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Webshop\PaymentOptions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The stock holds of new webshop orders, as the old shop had them (ADR 0046): an unpaid online order holds its stock for
 * 30 minutes and an order on account or a prepaid sales order for the days in the payment options (0 = until shipped or
 * cancelled). Every few
 * minutes the stock of an order whose hold has passed is freed; the order stays. When the customer goes to the payment
 * page, or a payment comes in for an order that was freed, the stock is held again (what is still free, for a paid order).
 */
final class OrderReservations
{
    /** Minutes an unpaid online order holds its stock; going to the payment page starts them again. */
    public const int PAY_HOLD_MINUTES = 30;

    private const int BATCH = 200;

    public function __construct(
        private readonly OrderStock $stock,
        private readonly PaymentOptions $options,
    ) {}

    /**
     * Until when an order placed (or opened again) now holds its stock: an order on account, and a prepaid sales order,
     * whose bank payment takes days too (Melding: TAK-0371); null = until it is shipped or cancelled.
     */
    public function accountHoldUntil(): ?CarbonImmutable
    {
        $days = $this->options->accountHoldDays();

        return $days === 0 ? null : CarbonImmutable::now()->addDays($days);
    }

    /**
     * The same for an order by bank transfer that a customer placed in the shop. Anybody can place one, so its hold always
     * ends, also when orders on account keep their stock until they are shipped (Melding: TAK-0660).
     */
    public function transferHoldUntil(): CarbonImmutable
    {
        return $this->accountHoldUntil() ?? CarbonImmutable::now()->addDays(PaymentOptions::DEFAULT_ACCOUNT_HOLD_DAYS);
    }

    /**
     * Frees the stock of orders whose hold has passed. An online order with a payment still running keeps it.
     *
     * @return int the number of orders freed
     */
    public function release(): int
    {
        $freed = 0;
        $orders = WebOrder::query()->select(['id', 'tenant_id', 'number', 'payment_method'])
            ->where('status', WebOrder::NEW)
            ->whereNull('reservation_released_at')
            ->where(fn (Builder|\Illuminate\Database\Eloquent\Builder $query) => $query
                ->where(fn ($online) => $online->where('payment_method', WebOrder::ONLINE)
                    ->where(fn ($unpaid) => $unpaid->whereNull('pay_status')->orWhere('pay_status', '!=', WebOrder::PAY_PAID))
                    ->where('stock_hold_until', '<=', now()))
                ->orWhere(fn ($account) => $account->where('payment_method', WebOrder::ON_ACCOUNT)->where('reserved_until', '<=', now())))
            ->orderBy('created_at')->limit(self::BATCH)->get();
        foreach ($orders as $listed) {
            try {
                if ($this->free($listed)) {
                    $freed++;
                }
            } catch (Throwable $error) {
                Log::warning('Webshop stock hold not released', ['order' => $listed->number, 'error' => $error::class]);
            }
        }

        return $freed;
    }

    /**
     * The customer goes to the payment page: the hold starts again, and stock that was freed is held again when it is
     * still there. Never longer than the hold hours after the order was placed.
     *
     * @throws OrderRefused 409 `cart_not_orderable` when the stock is no longer there
     */
    public function holdForPayment(WebOrder $order): void
    {
        DB::transaction(function () use ($order): void {
            $current = WebOrder::query()->whereKey($order->id)->lockForUpdate()->first(['id', 'status', 'created_at', 'reservation_released_at', 'pay_status', 'payment_method', 'source', 'bank_transfer', 'stock_hold_until']);
            if ($current === null || $current->status !== WebOrder::NEW) {
                return;
            }
            if ($current->reservation_released_at !== null && $current->pay_status !== WebOrder::PAY_EXPIRED) {
                $this->stock->reserve($order, self::stockLines($order));
            }
            $until = now()->toImmutable()->addMinutes(self::PAY_HOLD_MINUTES);
            if ($current->isPrepaidSale()) {
                // Holds its stock for days (or without end): going to the payment page never makes that shorter.
                $hold = $current->stock_hold_until === null || $current->stock_hold_until->greaterThan($until) ? $current->stock_hold_until : $until;
            } else {
                $limit = $current->created_at?->addHours($this->options->holdHours());
                $hold = $limit !== null && $limit->lessThan($until) ? $limit : $until;
            }
            DB::table('web_orders')->where('id', $order->id)->where('tenant_id', $order->tenant_id)->update([
                'stock_hold_until' => $hold,
                'reservation_released_at' => null,
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * A payment came in for an order whose stock was freed: hold what is still free (the order is paid, never refused).
     */
    public function holdAfterPayment(WebOrder $order): void
    {
        DB::transaction(function () use ($order): void {
            $released = DB::table('web_orders')->where('id', $order->id)->where('tenant_id', $order->tenant_id)
                ->whereNotNull('reservation_released_at')->lockForUpdate()->exists();
            if (! $released) {
                return;
            }
            $this->stock->reserveAvailable($order, self::stockLines($order));
            DB::table('web_orders')->where('id', $order->id)->where('tenant_id', $order->tenant_id)
                ->update(['reservation_released_at' => null, 'updated_at' => now()]);
        });
    }

    /**
     * The quantities of an order in the base unit of each article, as OrderStock::reserve wants them.
     *
     * @return list<array{article_id: string, qty: int}>
     */
    public static function stockLines(WebOrder $order): array
    {
        $lines = [];
        foreach (WebOrderLine::query()->select(['article_id', 'qty', 'stock_per'])->where('web_order_id', $order->id)->whereNotNull('article_id')->orderBy('position')->get() as $line) {
            $lines[] = ['article_id' => (string) $line->article_id, 'qty' => $line->qty * $line->stock_per];
        }

        return $lines;
    }

    private function free(WebOrder $listed): bool
    {
        return DB::transaction(function () use ($listed): bool {
            $order = WebOrder::query()->whereKey($listed->id)->lockForUpdate()->first();
            if ($order === null || $order->status !== WebOrder::NEW || $order->reservation_released_at !== null) {
                return false;
            }
            if ($order->payment_method === WebOrder::ONLINE) {
                if ($order->pay_status === WebOrder::PAY_PAID || WebOrderPayment::query()->where('web_order_id', $order->id)->whereIn('status', OrderPayments::RUNNING)->exists()) {
                    return false;
                }
                if ($order->stock_hold_until === null || $order->stock_hold_until->isFuture()) {
                    return false;
                }
            } elseif ($order->reserved_until === null || $order->reserved_until->isFuture()) {
                return false;
            }
            $this->stock->release($order);
            DB::table('web_orders')->where('id', $order->id)->where('tenant_id', $order->tenant_id)
                ->update(['reservation_released_at' => now(), 'updated_at' => now()]);

            return true;
        });
    }
}
