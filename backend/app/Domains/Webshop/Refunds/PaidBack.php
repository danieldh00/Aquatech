<?php

namespace App\Domains\Webshop\Refunds;

use App\Domains\Invoices\Invoice;
use App\Support\Tenancy\Tenancy;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the refunds of an order mean for the order itself (Melding: TAK-0529): whether the whole payment went back, so it is
 * not delivered any more and may be cancelled, and what still has to be credited. Only a payment that counted for the
 * order matters: a double payment, one after cancelling or one with a wrong amount (`uncounted_reason`) says nothing.
 */
final class PaidBack
{
    /** A payment `p` that counted for its order. */
    private const string COUNTED = "p.status = 'paid' and not exists (select 1 from web_order_refunds u where u.tenant_id = p.tenant_id"
        .' and u.web_order_id = p.web_order_id and u.provider_payment_id = p.provider_id and u.uncounted_reason is not null)';

    /** Refunds on their way count too: nobody should pick such an order. */
    private const string HOLDING = "('aangevraagd', 'bezig', 'terugbetaald')";

    private const string DONE = "('terugbetaald')";

    /**
     * SQL condition on `web_orders`: there is a counted payment and every one went back completely.
     *
     * @return literal-string
     */
    private static function sql(bool $onTheirWay): string
    {
        return 'exists (select 1 from web_order_payments p where p.tenant_id = web_orders.tenant_id and p.web_order_id = web_orders.id and '.self::COUNTED.')'
            .' and not exists (select 1 from web_order_payments p where p.tenant_id = web_orders.tenant_id and p.web_order_id = web_orders.id and '.self::COUNTED
            .' and p.amount_cents > (select coalesce(sum(r.amount_cents), 0) from web_order_refunds r where r.tenant_id = p.tenant_id and r.web_order_id = p.web_order_id'
            .' and r.provider_payment_id = p.provider_id and r.status in '.($onTheirWay ? self::HOLDING : self::DONE).'))';
    }

    /**
     * Leaves the orders out whose whole payment went back or is on its way back.
     *
     * @template T of Builder
     *
     * @param  T  $orders  a query on `web_orders`
     * @return T
     */
    public static function without(Builder $orders): Builder
    {
        $orders->whereRaw('not ('.self::sql(true).')');

        return $orders;
    }

    /**
     * `terugbetaald` when the whole payment of the order went back, `onderweg` when that is asked but not done yet, else null.
     *
     * @return 'terugbetaald'|'onderweg'|null
     */
    public static function state(string $orderId): ?string
    {
        foreach (['terugbetaald' => false, 'onderweg' => true] as $state => $onTheirWay) {
            if (DB::table('web_orders')->where('tenant_id', app(Tenancy::class)->id())->where('id', $orderId)->whereRaw(self::sql($onTheirWay))->exists()) {
                return $state;
            }
        }

        return null;
    }

    /**
     * Keeps the orders with money that went back without a return and is not on a final credit note yet. A return has its
     * own credit note; an order without a final invoice has nothing to credit.
     *
     * @template T of Builder
     *
     * @param  T  $orders  a query on `web_orders`
     * @return T
     */
    public static function uncredited(Builder $orders): Builder
    {
        // Only an order with such a refund can qualify; asking that first keeps the sums off every other order (every bell asks this).
        $orders->whereRaw("exists (select 1 from web_order_refunds x where x.tenant_id = web_orders.tenant_id and x.web_order_id = web_orders.id and x.status = 'terugbetaald' and x.web_return_id is null)")
            ->whereRaw(self::UNCREDITED.' > 0');

        return $orders;
    }

    /** What is refunded without a return and not on a final credit note yet, in cents. */
    public static function uncreditedCents(string $orderId): int
    {
        $cents = DB::table('web_orders')->where('tenant_id', app(Tenancy::class)->id())->where('id', $orderId)->selectRaw(self::UNCREDITED.' as cents')->value('cents');

        return is_numeric($cents) ? max(0, (int) $cents) : 0;
    }

    /**
     * What went back or is on its way without a return, above what is credited for it, in cents. Unlike uncreditedCents it
     * also counts refunds on their way, credit notes that are still a draft and an order without an invoice: the question
     * here is what the customer already gets.
     */
    public static function aheadOfCredit(string $orderId): int
    {
        $refunded = WebOrderRefund::query()->where('web_order_id', $orderId)->whereIn('status', WebOrderRefund::HOLDING)
            ->whereNull('web_return_id')->whereNull('uncounted_reason')->sum('amount_cents');
        $credited = Invoice::query()->where('web_order_id', $orderId)->where('kind', Invoice::CREDIT)->whereNull('web_return_id')->sum('total_cents');

        return max(0, (int) $refunded + (int) $credited);
    }

    private const string UNCREDITED = "(case when exists (select 1 from invoices i where i.tenant_id = web_orders.tenant_id and i.web_order_id = web_orders.id and i.kind = 'factuur' and i.status <> 'concept') then"
        .' (select coalesce(sum(r.amount_cents), 0) from web_order_refunds r join web_order_payments p on p.tenant_id = r.tenant_id and p.web_order_id = r.web_order_id and p.provider_id = r.provider_payment_id'
        ." where r.tenant_id = web_orders.tenant_id and r.web_order_id = web_orders.id and r.status = 'terugbetaald' and r.web_return_id is null and ".self::COUNTED.')'
        .' + (select coalesce(sum(c.total_cents), 0) from invoices c where c.tenant_id = web_orders.tenant_id and c.web_order_id = web_orders.id'
        ." and c.kind = 'credit' and c.status <> 'concept' and c.web_return_id is null) else 0 end)";
}
