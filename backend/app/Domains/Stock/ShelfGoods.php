<?php

namespace App\Domains\Stock;

use App\Domains\StockCounts\OffShelf;
use Illuminate\Container\Attributes\Bind;

/**
 * Goods that are off the shelf for a job or an order but not booked off yet (ADR 0180). Whoever sets the stock to what lies on
 * the shelf adds them, else the later nacalculatie or shipment books them off a second time (Melding: TAK-0548). The domain
 * StockCounts owns the rule and implements this interface (OffShelf).
 */
#[Bind(OffShelf::class)]
interface ShelfGoods
{
    /**
     * What is off the shelf now, per article that has any. An order in picking gives the most the picker can have.
     *
     * @param  list<string>  $articleIds
     * @return array<string, list<array{type: 'job'|'order', id: string, number: string, quantity: int}>>
     */
    public function now(array $articleIds): array;

    /**
     * What of it counts for a quantity counted now, per article that has any: a job always, an order in picking only for what
     * is missing. The text names the documents ("4 bij werkorder WO-2026-0004").
     *
     * @param  array<string, array{counted: int, on_hand: int}>  $counts  article id => ten-thousandths
     * @param  string|null  $exceptOrderId  the order whose own picker counts: its goods are in the counted quantity
     * @return array<string, array{quantity: int, text: string}>
     */
    public function counting(array $counts, ?string $exceptOrderId = null): array;
}
