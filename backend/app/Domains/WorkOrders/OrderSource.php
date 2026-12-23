<?php

namespace App\Domains\WorkOrders;

use App\Domains\Invoices\InvoiceBook;
use App\Domains\Webshop\Orders\OrderWorkOrderSource;
use Illuminate\Container\Attributes\Bind;

/**
 * What Werkorders needs from the sales orders (ADR 0170): an order to make a work order from, handing its material over
 * and giving it back, and its invoice as a draft. Werkorders never reads the order tables itself.
 *
 * @phpstan-import-type Draft from InvoiceBook
 *
 * @phpstan-type OrderForWorkOrder array{id: string, number: string, customer_id: string|null, customer: array<string, string|null>, quote_id: string|null, note: string, movable: bool, lines: list<array{article_id: string|null, code: string, description: string, quantity_hundredths: int, unit: string}>}
 */
#[Bind(OrderWorkOrderSource::class)]
interface OrderSource
{
    /**
     * Open sales orders without a live work order, newest first, for the choice "Uit bestelling".
     *
     * @return list<array{id: string, number: string, title: string, customer_name: string, date: string|null}>
     */
    public function plannable(string $search, int $limit): array;

    /**
     * The order, locked for this transaction, or null when there is none (or not in this organisation). `movable`: nothing
     * was done with it yet, so its material can go to a work order. A cancelled order gives null too.
     *
     * @return OrderForWorkOrder|null
     */
    public function forWorkOrder(string $orderId): ?array;

    /** Hands the material over: the order gets the status `werkorder` and frees its reservation. False when it is not movable (any more). */
    public function handOver(string $orderId): bool;

    /** Whether the order has handed its material over to a work order and not got it back. */
    public function handedOver(string $orderId): bool;

    /** The work order is gone: the order is new again and reserves what is free. Does nothing when it was not handed over. */
    public function takeBack(string $orderId): void;

    /**
     * What the sales orders next to these work orders deliver themselves: the linked order that kept its material, and the
     * orders of the same quote. Whatever an order delivers it also reserves, books off and invoices, so the work order does not.
     *
     * @param  list<WorkOrder>  $workOrders
     * @return array<string, array<string, int>> work order id => article id => hundredths
     */
    public function delivered(array $workOrders): array;

    /**
     * Which of these quotes have a sales order that is not cancelled: that order invoices everything but the labour.
     *
     * @param  list<string>  $quoteIds
     * @return list<string>
     */
    public function quotesWithOrder(array $quoteIds): array;

    /**
     * The invoice of the order as it was agreed (lines, prices, shipping, VAT), or null when the order is gone.
     *
     * @return Draft|null
     */
    public function invoiceDraft(string $orderId): ?array;

    /**
     * What the invoices of these orders bring in: the lines, prices and VAT of invoiceDraft(), without customer. An order that
     * is gone is left out. The number of queries does not depend on the number of orders.
     *
     * @param  list<string>  $orderIds
     * @return array<string, Draft>
     */
    public function agreed(array $orderIds): array;
}
