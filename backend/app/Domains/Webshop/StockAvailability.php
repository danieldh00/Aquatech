<?php

namespace App\Domains\Webshop;

use App\Domains\Stock\ShopStockAvailability;
use Illuminate\Container\Attributes\Bind;

/**
 * Free stock per article for the webshop: on hand minus reservations, in the base unit. The domain Voorraad provides
 * the implementation (ADR 0030, 0045); `NoStockInformation` stays for tests that want unknown stock.
 */
#[Bind(ShopStockAvailability::class)]
interface StockAvailability
{
    /**
     * Free stock of these articles. An article that is missing from the answer has unknown stock.
     *
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    public function available(array $articleIds): array;
}
