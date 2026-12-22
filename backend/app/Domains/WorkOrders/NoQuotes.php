<?php

namespace App\Domains\WorkOrders;

/**
 * The quote source while the domain Offertes is not in the new stack: there are no quotes, so a work order stands on
 * its own and its invoice is built from what was booked.
 */
final class NoQuotes implements QuoteSource
{
    /**
     * No quotes to choose from.
     */
    public function plannable(string $search, ?string $ownerId, int $limit): array
    {
        return [];
    }

    /**
     * No quote.
     */
    public function forWorkOrder(string $quoteId): ?array
    {
        return null;
    }

    /**
     * No quote, so no invoice from a quote.
     */
    public function finalInvoiceDraft(string $quoteId): ?array
    {
        return null;
    }

    /**
     * No quote, so the costing uses the work order itself.
     */
    public function forCosting(string $quoteId): ?array
    {
        return null;
    }
}
