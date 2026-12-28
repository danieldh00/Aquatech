<?php

namespace App\Domains\Orderpick;

use App\Domains\Stock\StockShipmentStock;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

/**
 * Stock for shipping (ADR 0055). The domain Voorraad implements this interface (StockShipmentStock): it books the
 * picked quantities off the stock and shrinks the reservation of the order to what is still to be shipped.
 */
#[Bind(StockShipmentStock::class)]
interface ShipmentStock
{
    /**
     * On hand in whole base units and the warehouse location per article; unknown articles are left out and
     * an article whose stock is not kept always has enough. A composed
     * product (Melding: TAK-0373) also has its `parts`: the quantity per piece and the stock of each part, both in
     * ten-thousandths, and where it lies.
     *
     * @param  list<string>  $articleIds
     * @return array<string, array{on_hand: int, location: string, parts?: list<array{article_id: string, quantity: int, on_hand: int, location: string}>}>
     */
    public function snapshot(array $articleIds): array;

    /**
     * The articles per order that neither the reservation of the order nor the free stock covers. The free stock is
     * shared: with 1 free, two orders that each miss 1 are both in the answer. An article whose stock is not kept, or a
     * composed product (its parts are held instead), is never short.
     *
     * @param  array<string, array<string, int>>  $open  order id => article id => whole base units
     * @return array<string, list<string>>
     */
    public function short(array $open): array;

    /**
     * What these orders reserve together per article, in ten-thousandths.
     *
     * @param  list<string>  $orderIds
     * @return array<string, int>
     */
    public function reservedBy(array $orderIds): array;

    /**
     * The walking route of the warehouse (Melding: TAK-0049): lower-case location code => place in the route. Codes that
     * are not in the route are not in the map.
     *
     * @return array<string, int>
     */
    public function routeOrder(): array;

    /**
     * Books a shipment off the stock, inside the caller's transaction. Refuses (ShipmentRefused, 409
     * `not_enough_stock`) when an article has less on hand than picked; a composed product may also be made from its parts.
     *
     * @param  array<string, int>  $picked  article id => whole base units leaving now
     * @param  array<string, int>  $remaining  article id => whole base units the order still has to ship (the new reservation)
     *
     * @throws ShipmentRefused
     */
    public function issue(string $orderId, string $orderNumber, array $picked, array $remaining, ?User $actor): void;

    /**
     * Corrects the stock of an article to the quantity the picker counted (movement `correctie`, source
     * `bestelling:<number>`), inside the caller's transaction. What is off the shelf for a job or another order stays in the
     * books (ADR 0180). Returns the stock before and after, in whole base units.
     *
     * @return array{before: int, after: int}
     *
     * @throws ShipmentRefused
     */
    public function correct(string $articleId, int $actual, string $orderId, string $orderNumber, ?User $actor): array;
}
