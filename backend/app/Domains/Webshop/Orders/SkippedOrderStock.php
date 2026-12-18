<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Stock\StockSkippedOrderStock;
use Illuminate\Container\Attributes\Bind;

/**
 * Stock reservations of old webshop orders that were not taken over (ADR 0049, ADR 0090). The stock import copies the
 * reservations of the old app with their order id; an order the order import skips (unreadable, number clash) would
 * leave its reservation behind without an order. The domain Voorraad frees them (StockSkippedOrderStock). Since the
 * foreign keys of TAK-0199 a reservation only comes over once its order is here, so this is a safety net only.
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
