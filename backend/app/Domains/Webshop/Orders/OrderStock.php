<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Stock\StockOrderStock;
use Illuminate\Container\Attributes\Bind;

/**
 * Stock reservations of webshop orders (ADR 0046). Reservations belong to the domain Voorraad; that domain
 * implements this interface (StockOrderStock, ADR 0032). NoOrderStock reserves nothing, for tests about other things.
 */
#[Bind(StockOrderStock::class)]
interface OrderStock
{
    /**
     * Reserves the stock of a new order. Runs inside the transaction that places the order: an exception undoes the order.
     *
     * @param  list<array{article_id: string, qty: int}>  $lines  quantities in the base unit of the article
     */
    public function reserve(WebOrder $order, array $lines): void;

    /**
     * Frees what an order still holds (cancelled, or the online payment expired).
     */
    public function release(WebOrder $order): void;
}
