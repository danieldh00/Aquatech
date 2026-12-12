<?php

namespace App\Domains\Webshop;

use Illuminate\Container\Attributes\Bind;

/**
 * Free stock per article for the webshop: on hand minus reservations, in the base unit. The domain Voorraad provides
 * the real implementation by pointing the Bind attribute at its own class; until then nothing is known and the shop
 * does not limit ordering (ADR 0045).
 */
#[Bind(NoStockInformation::class)]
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
