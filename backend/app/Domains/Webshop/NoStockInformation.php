<?php

namespace App\Domains\Webshop;

/**
 * Stand-in until the domain Voorraad is in the new stack: no stock is known.
 */
final class NoStockInformation implements StockAvailability
{
    public function available(array $articleIds): array
    {
        return [];
    }
}
