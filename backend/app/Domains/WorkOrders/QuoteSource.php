<?php

namespace App\Domains\WorkOrders;

use App\Domains\Invoices\InvoiceBook;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Quotes\QuoteWorkOrderSource;
use Illuminate\Container\Attributes\Bind;

/**
 * What Werkorders needs from Offertes (ADR 0080): an accepted quote to plan as a work order, and the final invoice of
 * that quote as a draft (the counting lines minus the deposits), to which the work order adds the approved Meerwerk.
 * Werkorders never reads the quote tables itself; Offertes answers through QuoteWorkOrderSource (NoQuotes stays for tests
 * without quotes).
 *
 * @phpstan-import-type QuoteForWorkOrder from WorkOrderBook
 * @phpstan-import-type Draft from InvoiceBook
 * @phpstan-import-type Links from InvoiceBook
 *
 * @phpstan-type CostingQuote array{lines: list<array{key: string, section: string, description: string, unit: string|null, quantity_hundredths: int, unit_price_cents: int}>, agreed: Draft}
 */
#[Bind(QuoteWorkOrderSource::class)]
interface QuoteSource
{
    /**
     * Accepted quotes without a live work order, newest first, for the choice "Uit geaccordeerde offerte".
     *
     * @param  string|null  $ownerId  only the quotes of this user; null for all
     * @return list<array{id: string, number: string, title: string, customer_name: string, date: string|null}>
     */
    public function plannable(string $search, ?string $ownerId, int $limit): array;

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
     *
     * @throws QuoteRefused
     */
    public function finalInvoiceDraft(string $quoteId): ?array;

    /**
     * Per quote the counting lines with their prices, and `agreed`: what its final invoice brings in, deposits included; for the
     * costing (ADR 0170). Next to a sales order of the quote only the labour and the posts, without the discount. A quote that is
     * gone is left out. The number of queries does not depend on the number of quotes.
     *
     * @param  list<string>  $quoteIds
     * @return array<string, CostingQuote>
     */
    public function forCosting(array $quoteIds): array;
}
