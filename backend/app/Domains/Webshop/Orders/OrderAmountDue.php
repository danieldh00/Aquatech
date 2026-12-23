<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\QuoteDeposits;
use App\Support\Money;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * What the customer pays up front for an order (Melding: TAK-0371): its total, or for an order from a quote its total
 * minus the deposit that was invoiced before. The part of the deposit that comes off is kept on the order
 * (`deposit_deduction`, cents incl. VAT per VAT rate), so two orders of one quote never both take it and the invoice of
 * the order deducts exactly what the customer did not pay again (WebOrderInvoicer).
 */
final class OrderAmountDue
{
    public function __construct(private readonly QuoteDeposits $deposits) {}

    /** What is due; for a paid order what was due. */
    public function cents(WebOrder $order): int
    {
        $deduction = $order->pay_status === WebOrder::PAY_PAID ? $order->deposit_deduction ?? [] : $this->deduction($order);

        return $order->total_incl_cents - array_sum($deduction);
    }

    /**
     * Keeps the deposit for this order and gives what is due. Call inside a transaction: the deposits of the quote stay
     * locked until the commit.
     */
    public function claim(WebOrder $order): int
    {
        $deduction = $this->deduction($order);
        $this->keep($order, $deduction);

        return $order->total_incl_cents - array_sum($deduction);
    }

    /**
     * Whether a payment of this amount pays the order now, and keeps the deduction that goes with it. Call with the order
     * locked. An amount that was asked before counts only while its deduction is still free for this order.
     */
    public function settles(WebOrder $order, int $cents): bool
    {
        $now = $this->deduction($order);
        $asked = $order->deposit_deduction ?? [];
        $stillFree = array_filter($asked, static fn (int $amount, int $rate): bool => $amount > ($now[$rate] ?? 0), ARRAY_FILTER_USE_BOTH) === [];
        foreach ([$now, ...($stillFree ? [$asked] : []), []] as $deduction) {
            if ($order->total_incl_cents - array_sum($deduction) === $cents) {
                $this->keep($order, $deduction);

                return true;
            }
        }

        return false;
    }

    /**
     * What was added to a paid order after its payment (OrderEditor): that has an invoice of its own, so it was never part
     * of the payment (Melding: TAK-0444).
     */
    public function addedAfterPayment(WebOrder $order): int
    {
        if ($order->pay_status !== WebOrder::PAY_PAID || $order->paid_at === null) {
            return 0;
        }

        return (int) DB::table('web_order_changes')->where('tenant_id', app(Tenancy::class)->id())->where('web_order_id', $order->id)
            ->where('created_at', '>=', $order->paid_at)->whereColumn('total_after_cents', '>', 'total_before_cents')
            ->sum(DB::raw('total_after_cents - total_before_cents'));
    }

    /** Whether a deposit invoice of the quote is still unpaid: that one comes first, the order counts it as paid. */
    public function depositOpen(WebOrder $order): bool
    {
        return $order->quote_id !== null && Invoice::query()->where('quote_id', $order->quote_id)->whereNotNull('deposit')
            ->where('kind', Invoice::INVOICE)->where('status', Invoice::FINAL)->whereNull('credited_at')->exists();
    }

    /**
     * The deposit that can come off this order now per VAT rate: never more than the order has on that rate.
     *
     * @return array<int, int>
     */
    private function deduction(WebOrder $order): array
    {
        if ($order->quote_id === null) {
            return [];
        }
        $open = $this->deposits->open($order->quote_id, $order->id);
        if ($open === []) {
            return [];
        }
        $amounts = [];
        foreach (WebOrderLine::query()->select(['vat_rate', 'line_excl_cents', 'line_incl_cents'])->where('web_order_id', $order->id)->get() as $line) {
            $amounts[$line->vat_rate] = ($amounts[$line->vat_rate] ?? 0) + ($order->prices_excl ? $line->line_excl_cents : $line->line_incl_cents);
        }
        $left = $order->total_incl_cents;
        $deduction = [];
        foreach ($open as $deposit) {
            $amount = $amounts[$deposit['rate']] ?? 0;
            $cents = min($deposit['gross_cents'], $order->prices_excl ? Money::incl($amount, $deposit['rate']) : $amount, $left);
            if ($cents > 0) {
                $deduction[$deposit['rate']] = $cents;
                $left -= $cents;
            }
        }

        return $deduction;
    }

    /**
     * @param  array<int, int>  $deduction
     */
    private function keep(WebOrder $order, array $deduction): void
    {
        if ($order->quote_id === null) {
            return;
        }
        // Only this column: the caller may hold an older copy of the order.
        WebOrder::query()->whereKey($order->id)->update(['deposit_deduction' => json_encode((object) $deduction, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        $order->deposit_deduction = $deduction;
        $order->syncOriginalAttribute('deposit_deduction');
    }
}
