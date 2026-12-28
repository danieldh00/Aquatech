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
     * Holds back other reservations until this transaction ends, so free stock that was just read is still free when it is
     * reserved. Reserving does this by itself.
     */
    public function lock(): void;

    /**
     * Reserves what is free of a new order made from a quote (ADR 0129) and reports the rest: an accepted quote is
     * never refused for stock, the order waits for the missing part. Runs inside the transaction of the order.
     *
     * @param  list<array{article_id: string, qty: int}>  $lines  quantities in the base unit of the article
     * @return list<array{article_id: string, wanted: int, reserved: int}> the articles with too little free stock
     */
    public function reserveAvailable(WebOrder $order, array $lines): array;

    /**
     * Gives an order that waits what is free of the articles it still needs, on top of what it holds; never takes anything
     * away (Melding: TAK-0543). Runs under lock(), oldest order first.
     *
     * @param  array<string, int>  $open  article id => pieces still to ship, in the base unit
     * @param  list<string>|null  $articleIds  only these articles; null = all, for an order that holds nothing any more
     * @return bool whether the order holds more than before
     */
    public function topUp(WebOrder $order, array $open, ?array $articleIds): bool;

    /**
     * The orders that can be shipped in full and could not before these goods came in.
     *
     * @param  array<string, array<string, int>>  $open  in turn: order id => article id => pieces still to ship, in the base unit
     * @param  list<string>  $served  the orders topUp() gave something
     * @param  array<string, string>  $received  article id => received quantity, as decimal text
     * @return list<string>
     */
    public function completedBy(array $open, array $served, array $received): array;

    /**
     * Books off at once the quantities of an order made from a quote that are not whole units (2,5 m): such a line has
     * no article on the order, so nothing else would ever take it from stock (Melding: TAK-0331).
     * Runs inside the transaction of the order; never refuses for stock.
     *
     * @param  list<array{article_id: string, hundredths: int}>  $lines
     */
    public function issueFractions(WebOrder $order, array $lines): void;

    /**
     * Books back what `issueFractions` booked off, when the order is cancelled. Does nothing twice.
     */
    public function returnFractions(WebOrder $order): void;

    /**
     * What `issueFractions` booked off and is still off, per order.
     *
     * @param  list<string>  $orderNumbers
     * @return array<string, array<string, int>> order number => article id => hundredths
     */
    public function issuedFractions(array $orderNumbers): array;

    /**
     * Frees what an order still holds (cancelled, or the online payment expired).
     */
    public function release(WebOrder $order): void;
}
