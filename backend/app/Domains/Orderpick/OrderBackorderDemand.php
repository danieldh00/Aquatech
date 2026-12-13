<?php

namespace App\Domains\Orderpick;

use App\Domains\Purchasing\BackorderDemand;
use App\Domains\Purchasing\Quantity;

/**
 * The open backorder per article for the purchase proposal (TAK-0023): what is still to be shipped on orders that had a
 * shipment or stayed behind at a pick, in base units. Orderpick owns the shipments, so the sum is made here.
 */
final class OrderBackorderDemand implements BackorderDemand
{
    public function __construct(private readonly OrderSource $orders) {}

    public function perArticle(): array
    {
        $orders = $this->orders->withBackorders(Picking::LIST_LIMIT);
        $lineIds = [];
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                $lineIds[] = $line->id;
            }
        }
        $shipped = Shipments::shippedPerLine($lineIds);
        $demand = [];
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                $remaining = $line->qty - ($shipped[$line->id] ?? 0);
                if ($line->articleId === null || $remaining <= 0) {
                    continue;
                }
                $demand[$line->articleId]['units'] = ($demand[$line->articleId]['units'] ?? 0) + $remaining * $line->stockPer * Quantity::SCALE;
                $numbers = $demand[$line->articleId]['orders'] ?? [];
                if (! in_array($order->number, $numbers, true)) {
                    $numbers[] = $order->number;
                }
                $demand[$line->articleId]['orders'] = $numbers;
            }
        }

        return $demand;
    }
}
