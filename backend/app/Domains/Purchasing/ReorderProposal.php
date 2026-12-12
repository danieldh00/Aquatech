<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\PurchasePrices;

/**
 * The purchase proposal: every stock-managed article whose available stock (on hand minus reserved) plus what is on
 * its way is below its minimum, ordered up to "order up to" (empty = twice the minimum) and rounded up to the order
 * multiple of the preferred supplier. The amount is at the price of that supplier, else the purchase price of the
 * article; no price stays unknown.
 */
final class ReorderProposal
{
    public function __construct(
        private readonly StockGateway $stock,
        private readonly PurchasePrices $articles,
        private readonly PurchaseOrders $orders,
    ) {}

    /**
     * @return list<array{article_id: string, code: string, name: string, unit: string, available_units: int, min_units: int, target_units: int, incoming_units: int, order_units: int, unit_cost_cents: int|null, amount_cents: int|null, supplier_id: string|null, supplier_sku: string}>
     */
    public function items(bool $excludeProposals = false): array
    {
        $levels = $this->stock->levels(null);
        if ($levels === []) {
            return [];
        }
        $incoming = $this->orders->incomingUnits(null, $excludeProposals);

        $below = [];
        foreach ($levels as $articleId => $level) {
            $available = Quantity::toUnits($level['on_hand']) - Quantity::toUnits($level['reserved']);
            $minimum = Quantity::toUnits($level['min_qty']);
            if ($minimum > 0 && $available + ($incoming[$articleId] ?? 0) < $minimum) {
                $reorder = $level['reorder_qty'] === null ? null : Quantity::toUnits($level['reorder_qty']);
                $below[$articleId] = ['available' => $available, 'minimum' => $minimum, 'target' => $reorder !== null && $reorder >= $minimum ? $reorder : $minimum * 2];
            }
        }
        if ($below === []) {
            return [];
        }

        $ids = array_map('strval', array_keys($below));
        $articles = $this->articles->articles($ids);
        $links = $this->articles->supplierLinks($ids);
        $items = [];
        foreach ($below as $articleId => $numbers) {
            $article = $articles[$articleId] ?? null;
            if ($article === null || $article['is_group'] || $article['archived']) {
                continue;
            }
            $preferred = $links[$articleId][0] ?? null;
            $onTheWay = $incoming[$articleId] ?? 0;
            $orderUnits = Quantity::roundUpToPack($numbers['target'] - $numbers['available'] - $onTheWay, $preferred['order_qty'] ?? 1);
            if ($orderUnits <= 0) {
                continue;
            }
            $unitCost = $preferred['cost_price_cents'] ?? $article['cost_price_cents'];
            $items[] = [
                'article_id' => $article['id'],
                'code' => $article['code'],
                'name' => $article['name'],
                'unit' => $article['unit'],
                'available_units' => $numbers['available'],
                'min_units' => $numbers['minimum'],
                'target_units' => $numbers['target'],
                'incoming_units' => $onTheWay,
                'order_units' => $orderUnits,
                'unit_cost_cents' => $unitCost,
                'amount_cents' => $unitCost === null ? null : Quantity::amountCents($orderUnits, $unitCost),
                'supplier_id' => $preferred['supplier_id'] ?? null,
                'supplier_sku' => $preferred['supplier_sku'] ?? '',
            ];
        }
        usort($items, fn (array $left, array $right): int => strcmp($left['code'], $right['code']));

        return $items;
    }

    /**
     * Ids of articles whose real stock (on hand minus reserved) is at or above the minimum again, or that are no longer
     * stock-managed: their dismissal from the automatic proposals lapses.
     *
     * @param  list<string>  $articleIds
     * @return list<string>
     */
    public function recovered(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $levels = $this->stock->levels($articleIds);
        if ($levels === []) {
            // No stock known at all (stock not connected yet): keep every dismissal.
            return [];
        }
        $recovered = [];
        foreach ($articleIds as $articleId) {
            $level = $levels[$articleId] ?? null;
            if ($level === null || Quantity::toUnits($level['on_hand']) - Quantity::toUnits($level['reserved']) >= Quantity::toUnits($level['min_qty'])) {
                $recovered[] = $articleId;
            }
        }

        return $recovered;
    }
}
