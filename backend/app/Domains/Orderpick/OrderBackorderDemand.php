<?php

namespace App\Domains\Orderpick;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Purchasing\BackorderDemand;
use App\Domains\Purchasing\Quantity;

/**
 * The open backorder per article for the purchase proposal (TAK-0023): what is still to be shipped on orders that had a
 * shipment or stayed behind at a pick, or that were taken with too little stock (Melding: TAK-0529), in base units, and
 * what those orders hold of it. Orderpick owns the shipments, so the sum is made here.
 */
final class OrderBackorderDemand implements BackorderDemand
{
    public function __construct(private readonly OrderSource $orders, private readonly ShipmentStock $stock, private readonly ArticleDirectory $articles) {}

    public function perArticle(): array
    {
        $short = $this->stock->short($this->orders->untouched());
        $orders = $this->orders->withBackorders(Picking::LIST_LIMIT, array_keys($short));
        $lineIds = [];
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                $lineIds[] = $line->id;
            }
        }
        $shipped = Shipments::shippedPerLine($lineIds);
        $reserved = $this->stock->reservedBy(array_map(static fn (PickOrder $order): string => $order->id, $orders));
        $demand = [];
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                $remaining = $line->qty - ($shipped[$line->id] ?? 0);
                if ($line->articleId === null || $remaining <= 0) {
                    continue;
                }
                $demand[$line->articleId]['reserved'] = $reserved[$line->articleId] ?? 0;
                $demand[$line->articleId]['units'] = ($demand[$line->articleId]['units'] ?? 0) + $remaining * $line->stockPer * Quantity::SCALE;
                $numbers = $demand[$line->articleId]['orders'] ?? [];
                if (! in_array($order->number, $numbers, true)) {
                    $numbers[] = $order->number;
                }
                $demand[$line->articleId]['orders'] = $numbers;
            }
        }

        // An article whose stock is not kept is never bought for an order.
        return array_intersect_key($demand, array_filter($this->articles->byIds(array_map(strval(...), array_keys($demand))), static fn (array $article): bool => $article['stock_managed']));
    }
}
