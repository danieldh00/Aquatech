<?php

namespace App\Domains\Orderpick;

use App\Domains\Stock\Quantity;
use Carbon\CarbonImmutable;

/**
 * Which goods are with an order that is being picked but still in the books, for the stock count (Melding: TAK-0520). The stock
 * changes only when the shipment is booked. How much is picked at a moment is only on the device of the picker, so this
 * gives what the order still asks for when "Picken starten" is pressed: the most that can be off the shelf. The first shipment
 * after that ends the round; the rest is a backorder that is still to be picked. Shipments from before it belong to an
 * earlier round (an order opened again for added lines, or a first part shipped without "Picken starten").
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
        $shipments = Shipments::perOrder(array_map(static fn (PickOrder $order): string => $order->id, $orders));
        $goods = [];
        foreach ($orders as $order) {
            $startedAt = $order->pickingStartedAt;
            if ($startedAt === null) {
                continue;
            }
            $shippedAt = null;
            $earlier = [];
            foreach ($shipments[$order->id] ?? [] as $shipment) {
                if ($shipment['at']->greaterThanOrEqualTo($startedAt)) {
                    $shippedAt ??= $shipment['at'];

                    continue;
                }
                foreach ($shipment['lines'] as $lineId => $qty) {
                    $earlier[$lineId] = ($earlier[$lineId] ?? 0) + $qty;
                }
            }
            $quantities = [];
            foreach ($order->lines as $line) {
                if ($line->articleId !== null && in_array($line->articleId, $articleIds, true)) {
                    $quantities[$line->articleId] = ($quantities[$line->articleId] ?? 0) + max(0, $line->qty - ($earlier[$line->id] ?? 0)) * $line->stockPer * Quantity::SCALE;
                }
            }
            foreach ($quantities as $articleId => $quantity) {
                $goods[] = ['id' => $order->id, 'number' => $order->number, 'article_id' => $articleId, 'quantity' => $quantity, 'started_at' => $startedAt, 'shipped_at' => $shippedAt];
            }
        }

        return $goods;
    }
}
