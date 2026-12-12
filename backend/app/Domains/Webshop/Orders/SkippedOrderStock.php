<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Stock\StockSkippedOrderStock;
use Illuminate\Container\Attributes\Bind;

/**
 * Stock reservations of old webshop orders that were not taken over (ADR 0049, ADR 0080). The stock import copies the
 * reservations of the old app with their order id; an order the order import skips (unreadable, number clash) would
 * leave its reservation behind without an order. The domain Voorraad frees them (StockSkippedOrderStock).
 */
#[Bind(StockSkippedOrderStock::class)]
interface SkippedOrderStock
{
    /**
     * Frees the reservations of these order ids.
     *
     * @param  list<string>  $orderIds
     * @return int how many reservation rows were freed
     */
    public function release(array $orderIds): int;
}
