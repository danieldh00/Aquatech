<?php

namespace App\Domains\Stock\Files;

/**
 * What a file belongs to (Melding: TAK-0677): the column of `stock_files` with its value, and the movements of that receipt, so
 * the freight invoices booked on it can be found too: all movements with one source, or one movement.
 */
final readonly class StockFileOwner
{
    /**
     * @param  'batch'|'movement_id'|'order_id'|'freight_invoice_id'  $column
     */
    public function __construct(
        public string $column,
        public string $id,
        public ?string $source = null,
    ) {}
}
