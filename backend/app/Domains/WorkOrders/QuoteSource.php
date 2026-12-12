<?php

namespace App\Domains\WorkOrders;

use App\Domains\Invoices\InvoiceBook;
use App\Domains\Quotes\QuoteWorkOrderSource;
use Illuminate\Container\Attributes\Bind;

/**
 * What Werkorders needs from Offertes (ADR 0080): an accepted quote to plan as a work order, and the final invoice of
 * that quote as a draft (the counting lines minus the deposits), to which the work order adds the extra material.
 * Werkorders never reads the quote tables itself; Offertes answers through QuoteWorkOrderSource (NoQuotes stays for tests
 * without quotes).
 *
 * @phpstan-import-type QuoteForWorkOrder from WorkOrderBook
 * @phpstan-import-type Draft from InvoiceBook
 * @phpstan-import-type Links from InvoiceBook
 */
#[Bind(QuoteWorkOrderSource::class)]
interface QuoteSource
{
    /**
     * The quote with the fields a work order takes over, or null when there is none (or not in this organisation).
     *
     * @return QuoteForWorkOrder|null
     */
    public function forWorkOrder(string $quoteId): ?array;

    /**
     * The final invoice of the quote as a draft with its links, or null when there is no such quote.
     *
     * @return array{draft: Draft, links: Links}|null
     */
    public function finalInvoiceDraft(string $quoteId): ?array;
}
