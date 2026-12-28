<?php

namespace App\Domains\Orderpick;

use App\Domains\Webshop\Orders\FulfilmentOrders;
use Carbon\CarbonImmutable;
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
     * The pickable orders that had a shipment or stayed behind at a pick (backorders), and the given short ones, oldest first.
     *
     * @param  list<string>  $shortIds
     * @return list<PickOrder>
     */
    public function withBackorders(int $limit, array $shortIds = []): array;

    /**
     * What orders that can be picked and had no shipment or pick yet still need: order id => article id => whole base
     * units. Used to find the orders that were taken with too little stock (Melding: TAK-0529).
     *
     * @return array<string, array<string, int>>
     */
    public function untouched(): array;

    /**
     * The orders whose picking was started with one of these articles on them: still to ship, or shipped after `$since`.
     *
     * @param  list<string>  $articleIds
     * @return list<PickOrder>
     */
    public function inPicking(array $articleIds, CarbonImmutable $since): array;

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

    /**
     * Sets or clears the picking status of an order (TAK-0042); runs inside the caller's transaction. Start: a time and
     * a user; finish: also `$pickedAt`; cancel: all null.
     */
    public function setPicking(string $id, ?CarbonImmutable $startedAt, ?string $startedBy, ?CarbonImmutable $pickedAt): void;

    /** Whether the order has an additional invoice (a change of a paid order) that is not paid yet. */
    public function hasOpenSupplement(string $id): bool;
}
