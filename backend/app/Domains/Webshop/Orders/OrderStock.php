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
     * Reserves what is free of a new order made from a quote (ADR 0129) and reports the rest: an accepted quote is
     * never refused for stock, the order waits for the missing part. Runs inside the transaction of the order.
     *
     * @param  list<array{article_id: string, qty: int}>  $lines  quantities in the base unit of the article
     * @return list<array{article_id: string, wanted: int, reserved: int}> the articles with too little free stock
     */
    public function reserveAvailable(WebOrder $order, array $lines): array;

    /**
     * Frees what an order still holds (cancelled, or the online payment expired).
     */
    public function release(WebOrder $order): void;
}
