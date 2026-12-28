<?php

namespace App\Domains\Orderpick;

use App\Domains\Stock\Quantity;
use Carbon\CarbonImmutable;

/**
 * Which goods are with an order that is being picked but still in the books, for the stock count (Melding: TAK-0520). The stock
 * changes only when the shipment is booked. How much is picked at a moment is only on the device of the picker, so this
 * gives what the order asks for: the most that can be off the shelf. After a first shipment the rest is a backorder that
 * is still to be picked.
 */
final class PickedGoods
{
    public function __construct(private readonly OrderSource $orders) {}

    /**
     * @param  list<string>  $articleIds
     * @return list<array{id: string, number: string, article_id: string, quantity: int, started_at: CarbonImmutable, shipped_at: CarbonImmutable|null}>
     */
    public function of(array $articleIds, CarbonImmutable $since): array
    {
        $orders = $articleIds === [] ? [] : $this->orders->inPicking($articleIds, $since);
        $shipped = Shipments::firstShippedAt(array_map(static fn (PickOrder $order): string => $order->id, $orders));
        $goods = [];
        foreach ($orders as $order) {
            $quantities = [];
            foreach ($order->lines as $line) {
                if ($line->articleId !== null && in_array($line->articleId, $articleIds, true)) {
                    $quantities[$line->articleId] = ($quantities[$line->articleId] ?? 0) + $line->qty * $line->stockPer * Quantity::SCALE;
                }
            }
            foreach ($quantities as $articleId => $quantity) {
                if ($order->pickingStartedAt !== null) {
                    $goods[] = ['id' => $order->id, 'number' => $order->number, 'article_id' => $articleId, 'quantity' => $quantity, 'started_at' => $order->pickingStartedAt, 'shipped_at' => $shipped[$order->id] ?? null];
                }
            }
        }

        return $goods;
    }
}
