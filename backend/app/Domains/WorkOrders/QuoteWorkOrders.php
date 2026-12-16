<?php

namespace App\Domains\WorkOrders;

/**
 * Read-only view for the domain Quotes (ADR 0129): whether a quote already has a work order. A quote becomes either a
 * work order or a webshop order, never both (as in the old app), so the order and the work order never both reserve
 * and invoice the same material.
 */
final class QuoteWorkOrders
{
    /** Whether a (not deleted) work order was made from this quote. */
    public function exists(string $quoteId): bool
    {
        return WorkOrder::query()->where('quote_id', $quoteId)->whereNull('deleted_at')->exists();
    }

    /**
     * Whether a (not deleted) work order of this quote carries material (TAK-0144). A work order with only the labour
     * (made next to a sales order) does not stand in the way of converting the material into orders.
     */
    public function hasMaterial(string $quoteId): bool
    {
        return WorkOrder::query()->where('quote_id', $quoteId)->whereNull('deleted_at')
            ->whereRaw("jsonb_array_length(COALESCE(data->'materials', '[]'::jsonb)) > 0")->exists();
    }
}
