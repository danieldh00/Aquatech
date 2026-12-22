<?php

namespace App\Domains\Quotes;

use App\Domains\Webshop\Orders\QuoteOrderPlacer;
use App\Domains\WorkOrders\QuoteWorkOrders;

/**
 * Read-only view for the domain Invoices (Melding: TAK-0331): who takes the material of a quote out of stock. A work
 * order of the quote does it on the work order, a sales order of the quote when it is shipped. Only a quote with
 * neither leaves the stock to its own invoice.
 */
final class QuoteStockOwner
{
    public function __construct(
        private readonly QuoteWorkOrders $workOrders,
        private readonly QuoteOrderPlacer $orders,
    ) {}

    /** Whether the final invoice of this quote has to book its article lines off. */
    public function invoiceBooksStock(string $quoteId): bool
    {
        return ! $this->workOrders->exists($quoteId) && ! $this->orders->hasLiveOrder($quoteId);
    }
}
