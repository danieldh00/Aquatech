<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Container\Attributes\Bind;

/**
 * Stock reservations of webshop orders (ADR 0046). Reservations belong to the domain Voorraad; that domain binds its
 * own implementation by pointing the Bind attribute at its class. Until then an order reserves nothing.
 */
#[Bind(NoOrderStock::class)]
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
