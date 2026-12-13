<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\PurchasePrices;

/**
 * The purchase proposal: every stock-managed article whose available stock (on hand minus reserved) plus what is on
 * its way is below its minimum, ordered up to "order up to" (empty = twice the minimum) and rounded up to the order
 * multiple of the preferred supplier. The amount is at the price of that supplier, else the purchase price of the
 * article; no price stays unknown. Open backorder of customer orders (TAK-0023) comes on top: the proposal is at least the
 * backorder minus what is on its way, also for an article above its minimum.
 */
final class ReorderProposal
{
    public function __construct(
        private readonly StockGateway $stock,
        private readonly PurchasePrices $articles,
        private readonly PurchaseOrders $orders,
        private readonly BackorderDemand $backorders,
    ) {}

    /**
     * @return list<array{article_id: string, code: string, name: string, unit: string, available_units: int, min_units: int, target_units: int, incoming_units: int, backorder_units: int, backorder_orders: list<string>, pack_plan: list<array{name: string, qty: int, supplier_sku: string, cost_cents: int, count: int}>, order_units: int, unit_cost_cents: int|null, amount_cents: int|null, supplier_id: string|null, supplier_sku: string}>
     */
    public function items(bool $excludeProposals = false): array
    {
        $levels = $this->stock->levels(null);
        if ($levels === []) {
            return [];
        }
        $incoming = $this->orders->incomingUnits(null, $excludeProposals);
        $backorder = $this->backorders->perArticle();

        $below = [];
        foreach ($levels as $articleId => $level) {
            $available = Quantity::toUnits($level['on_hand']) - Quantity::toUnits($level['reserved']);
            $minimum = Quantity::toUnits($level['min_qty']);
            if ($minimum > 0 && $available + ($incoming[$articleId] ?? 0) < $minimum) {
                $reorder = $level['reorder_qty'] === null ? null : Quantity::toUnits($level['reorder_qty']);
                $below[$articleId] = ['available' => $available, 'minimum' => $minimum, 'target' => $reorder !== null && $reorder >= $minimum ? $reorder : $minimum * 2];
            }
        }
        foreach ($backorder as $articleId => $open) {
            if (! isset($below[$articleId]) && isset($levels[$articleId]) && $open['units'] > 0) {
                $available = Quantity::toUnits($levels[$articleId]['on_hand']) - Quantity::toUnits($levels[$articleId]['reserved']);
                $below[$articleId] = ['available' => $available, 'minimum' => Quantity::toUnits($levels[$articleId]['min_qty']), 'target' => $available];
            }
        }
        if ($below === []) {
            return [];
        }

        $ids = array_map('strval', array_keys($below));
        $articles = $this->articles->articles($ids);
        $links = $this->articles->supplierLinks($ids);
        $packs = $this->articles->preferredPacks($ids);
        $items = [];
        foreach ($below as $articleId => $numbers) {
            $article = $articles[$articleId] ?? null;
            if ($article === null || $article['is_group'] || $article['archived']) {
                continue;
            }
            $preferred = $links[$articleId][0] ?? null;
            $onTheWay = $incoming[$articleId] ?? 0;
            $open = $backorder[$articleId]['units'] ?? 0;
            $pack = $preferred['order_qty'] ?? 1;
            $orderUnits = max(
                Quantity::roundUpToPack($numbers['target'] - $numbers['available'] - $onTheWay, $pack),
                // The open backorder sits in the reservations, so only what the stock does not cover (negative available) is missing.
                $open > 0 ? Quantity::roundUpToPack(min($open, max(0, -$numbers['available'])) - $onTheWay, $pack) : 0,
            );
            if ($orderUnits <= 0) {
                continue;
            }
            $unitCost = $preferred['cost_price_cents'] ?? $article['cost_price_cents'];
            $amount = $unitCost === null ? null : Quantity::amountCents($orderUnits, $unitCost);
            $plan = $this->packPlan($packs[$articleId] ?? [], $orderUnits, $pack, $unitCost);
            if ($plan !== []) {
                $orderUnits = (int) array_sum(array_map(static fn (array $row): int => $row['qty'] * $row['count'], $plan)) * Quantity::SCALE;
                $amount = (int) array_sum(array_map(static fn (array $row): int => $row['cost_cents'] * $row['count'], $plan));
            }
            $items[] = [
                'article_id' => $article['id'],
                'code' => $article['code'],
                'name' => $article['name'],
                'unit' => $article['unit'],
                'available_units' => $numbers['available'],
                'min_units' => $numbers['minimum'],
                'target_units' => $numbers['target'],
                'incoming_units' => $onTheWay,
                'backorder_units' => $open,
                'backorder_orders' => $backorder[$articleId]['orders'] ?? [],
                'order_units' => $orderUnits,
                'unit_cost_cents' => $unitCost,
                'amount_cents' => $amount,
                'pack_plan' => $plan,
                'supplier_id' => $preferred['supplier_id'] ?? null,
                'supplier_sku' => $preferred['supplier_sku'] ?? '',
            ];
        }
        usort($items, fn (array $left, array $right): int => strcmp($left['code'], $right['code']));

        return $items;
    }

    /**
     * The cheapest combination of purchase packs for the need (TAK-0030); empty without packs, without a price on every
     * pack or when the need is not a whole number of pieces.
     *
     * @param  list<array{name: string, qty: int, supplier_sku: string, cost_price_cents: int|null}>  $packs
     * @return list<array{name: string, qty: int, supplier_sku: string, cost_cents: int, count: int}>
     */
    private function packPlan(array $packs, int $orderUnits, int $orderMultiple, ?int $unitCost): array
    {
        if ($packs === [] || $unitCost === null || $orderUnits % Quantity::SCALE !== 0) {
            return [];
        }
        $options = [['name' => '', 'qty' => max(1, $orderMultiple), 'supplier_sku' => '', 'cost_cents' => $unitCost * max(1, $orderMultiple)]];
        foreach ($packs as $pack) {
            if ($pack['cost_price_cents'] === null) {
                return [];
            }
            $options[] = ['name' => $pack['name'], 'qty' => $pack['qty'], 'supplier_sku' => $pack['supplier_sku'], 'cost_cents' => $pack['cost_price_cents']];
        }

        return PackPlan::cheapest(intdiv($orderUnits, Quantity::SCALE), $options) ?? [];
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
