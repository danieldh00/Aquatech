<?php

namespace App\Domains\Stock;

use App\Domains\Webshop\StockAvailability;

/**
 * Free stock for the webshop (ADR 0030, 0045): on hand minus reservations in whole base units, rounded down. Every
 * asked article is in the answer; an article without a stock level has 0.
 */
final class ShopStockAvailability implements StockAvailability
{
    public function __construct(private readonly StockDirectory $stock) {}

    /**
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    public function available(array $articleIds): array
    {
        return $this->stock->available($articleIds);
    }
}
