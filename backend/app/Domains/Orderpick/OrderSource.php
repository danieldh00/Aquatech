<?php

namespace App\Domains\Orderpick;

use App\Domains\Webshop\Orders\FulfilmentOrders;
use Illuminate\Container\Attributes\Bind;

/**
 * The webshop orders as the orderpick app needs them (ADR 0055). The domain Webshop owns the orders and implements
 * this interface (FulfilmentOrders); Orderpick never reads the order tables itself.
 */
#[Bind(FulfilmentOrders::class)]
interface OrderSource
{
    /**
     * The orders that can be picked now (status new, on account or paid online), oldest first.
     *
     * @return list<PickOrder>
     */
    public function pickable(int $limit): array;

    /**
     * The pickable orders that had a shipment or stayed behind at a pick (backorders), oldest first.
     *
     * @return list<PickOrder>
     */
    public function withBackorders(int $limit): array;

    /** One order, or null when unknown in this tenant. */
    public function find(string $id): ?PickOrder;

    /** The order locked for the current transaction (a pick, a label), or null when unknown. */
    public function lockForShipping(string $id): ?PickOrder;

    /** Marks a new order as shipped; false when it was not new anymore. Runs inside the caller's transaction. */
    public function markShipped(string $id): bool;

    /**
     * Remembers that the pre-pick packing slips of these orders were printed (shown as a pill in Te picken).
     *
     * @param  list<string>  $ids
     */
    public function markSlipsPrinted(array $ids): void;
}
