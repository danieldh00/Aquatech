<?php

namespace App\Domains\Purchasing;

use Illuminate\Container\Attributes\Bind;

/**
 * What Purchasing needs from the domain Stock (contract agreed with that domain, ADR 0035), answered by an adapter
 * around App\Domains\Stock\StockLedger. Tests bind a fake.
 */
#[Bind(LedgerStockGateway::class)]
interface StockGateway
{
    /**
     * Books received goods: a movement of kind `ontvangst` per line with the given source and a cost layer at the unit
     * cost (null = unknown, never guessed). Runs inside the caller's transaction and throws on any problem, so nothing
     * is left half written.
     *
     * @param  list<array{article_id: string, quantity: string, unit_cost_cents: int|null}>  $lines  quantity > 0 in the base unit
     */
    public function receive(array $lines, string $source, ?string $actorId): void;

    /**
     * Stock per article: on hand, reserved, minimum and order-up-to (empty = twice the minimum), as decimal strings.
     * Null = every stock-managed, active article that is not a group.
     *
     * @param  list<string>|null  $articleIds
     * @return array<string, array{on_hand: string, reserved: string, min_qty: string, reorder_qty: string|null}>
     */
    public function levels(?array $articleIds): array;

    /**
     * Composed products that still have to be made for an order hold their parts (ADR 0174, Melding: TAK-0373): per part
     * the held quantity in ten-thousandths (included in `reserved`) and the web orders it is for.
     *
     * @return array<string, array{units: int, web_order_ids: list<string>}>
     */
    public function partDemand(): array;

    /**
     * The composed products among these articles: they are made in house, never bought.
     *
     * @param  list<string>  $articleIds
     * @return list<string>
     */
    public function composed(array $articleIds): array;

    /**
     * Warehouse location per article id (empty text when none), for the goods receipt screen.
     *
     * @param  list<string>  $articleIds
     * @return array<string, string>
     */
    public function locations(array $articleIds): array;
}
