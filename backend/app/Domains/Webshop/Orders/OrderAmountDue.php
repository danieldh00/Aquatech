<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\WebOrderInvoicer;

/**
 * What the customer pays up front for an order (Melding: TAK-0371): its total, or for an order from a quote its total minus
 * the deposit that was invoiced before, exactly as the invoice of the order will deduct it.
 */
final class OrderAmountDue
{
    public function __construct(private readonly WebOrderInvoicer $invoicer) {}

    public function cents(WebOrder $order): int
    {
        return $order->quote_id === null ? $order->total_incl_cents : $this->invoicer->totalAfterDeposit($order);
    }

    /** Whether a deposit invoice of the quote is still unpaid: that one comes first, the order counts it as paid. */
    public function depositOpen(WebOrder $order): bool
    {
        return $order->quote_id !== null && Invoice::query()->where('quote_id', $order->quote_id)->whereNotNull('deposit')
            ->where('kind', Invoice::INVOICE)->where('status', Invoice::FINAL)->whereNull('credited_at')->exists();
    }
}
