<?php

namespace App\Domains\Stock;

use App\Domains\Articles\Composition\Compositions;
use App\Domains\Orderpick\ShipmentRefused;
use App\Domains\Orderpick\ShipmentStock;
use App\Models\User;

/**
 * Shipping of webshop orders (ADR 0055): the picked quantities leave the stock as an issue (source
 * `webshop:<number>`), and the reservation of the order shrinks to what it still has to ship. Runs inside the
 * transaction of the shipment; the stock rows are locked in a fixed order before anything is checked.
 */
final class StockShipmentStock implements ShipmentStock
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly Reservations $reservations,
        private readonly WarehouseLocations $locations,
        private readonly Compositions $compositions,
        private readonly ShelfGoods $shelfGoods,
        private readonly StockDirectory $directory,
    ) {}

    public function snapshot(array $articleIds): array
    {
        $parts = $this->compositions->stockPartsOf($articleIds);
        $levels = $this->ledger->snapshot([...$articleIds, ...array_column(array_merge(...array_values($parts)), 'article_id')]);
        $snapshot = [];
        $untracked = array_flip($this->ledger->untracked($articleIds));
        foreach ($articleIds as $articleId) {
            if (isset($untracked[$articleId])) {
                $snapshot[$articleId] = ['on_hand' => intdiv(StockBudget::AS_MANY_AS_POSSIBLE, Quantity::SCALE), 'location' => $levels[$articleId]['location'] ?? ''];

                continue;
            }
            if (! isset($levels[$articleId]) && ! isset($parts[$articleId])) {
                continue;
            }
            $snapshot[$articleId] = ['on_hand' => max(0, intdiv($levels[$articleId]['on_hand'] ?? 0, Quantity::SCALE)), 'location' => $levels[$articleId]['location'] ?? ''];
            foreach ($parts[$articleId] ?? [] as $part) {
                $snapshot[$articleId]['parts'][] = [...$part, 'on_hand' => $levels[$part['article_id']]['on_hand'] ?? 0, 'location' => $levels[$part['article_id']]['location'] ?? ''];
            }
        }

        return $snapshot;
    }

    public function short(array $open): array
    {
        $articleIds = array_values(array_unique(array_merge(...array_values(array_map(array_keys(...), $open)))));
        if ($articleIds === []) {
            return [];
        }
        $skip = array_flip($this->ledger->untracked($articleIds)) + $this->compositions->stockPartsOf($articleIds);
        $reserved = $this->reservations->perOwner(Reservations::WEB_ORDER, array_keys($open));
        $missing = [];
        foreach ($open as $orderId => $articles) {
            foreach ($articles as $articleId => $pieces) {
                $units = $pieces * Quantity::SCALE - ($reserved[$orderId][$articleId] ?? 0);
                if ($units > 0 && ! isset($skip[$articleId])) {
                    $missing[$articleId][$orderId] = $units;
                }
            }
        }
        $free = $this->directory->free(array_keys($missing));
        $short = [];
        foreach ($missing as $articleId => $orders) {
            if (array_sum($orders) > max(0, $free[$articleId] ?? 0)) {
                foreach (array_keys($orders) as $orderId) {
                    $short[$orderId][] = $articleId;
                }
            }
        }

        return $short;
    }

    public function reservedBy(array $orderIds): array
    {
        $totals = [];
        foreach ($this->reservations->perOwner(Reservations::WEB_ORDER, $orderIds) as $articles) {
            foreach ($articles as $articleId => $units) {
                $totals[$articleId] = ($totals[$articleId] ?? 0) + $units;
            }
        }

        return $totals;
    }

    public function routeOrder(): array
    {
        return $this->locations->routeOrder();
    }

    public function issue(string $orderId, string $orderNumber, array $picked, array $remaining, ?User $actor): void
    {
        $untracked = array_flip($this->ledger->untracked(array_keys($picked + $remaining)));
        $picked = array_diff_key($picked, $untracked);
        $remaining = array_diff_key($remaining, $untracked);
        $this->ledger->lockArticles(array_keys($picked));
        $parts = $this->compositions->stockPartsOf(array_keys($picked));
        $levels = $this->ledger->snapshot([...array_keys($picked), ...array_column(array_merge(...array_values($parts)), 'article_id')]);
        $given = (new StockBudget(array_map(static fn (array $row): int => $row['on_hand'], $levels), $parts))->takeAll($picked);
        $short = array_keys(array_filter($picked, static fn (int $qty, string $articleId): bool => $qty > ($given[$articleId] ?? 0), ARRAY_FILTER_USE_BOTH));
        if ($short !== []) {
            throw new ShipmentRefused(409, 'not_enough_stock', ['short' => $short]);
        }
        // Loose articles first: the pieces of a composed product that are still made take what is left of the parts.
        uksort($picked, static fn (string $left, string $right): int => isset($parts[$left]) <=> isset($parts[$right]));
        foreach ($picked as $articleId => $qty) {
            if ($qty > 0) {
                try {
                    $this->ledger->book($articleId, -$qty * Quantity::SCALE, StockMovement::ISSUE, 'webshop:'.$orderNumber, '', $actor);
                } catch (StockException $error) {
                    throw new ShipmentRefused(409, 'article_refused', ['article_id' => $articleId], message: $error->getMessage());
                }
            }
        }
        $this->reservations->replace(Reservations::WEB_ORDER, $orderId, array_map(static fn (int $qty): int => $qty * Quantity::SCALE, $remaining));
    }

    public function correct(string $articleId, int $actual, string $orderId, string $orderNumber, ?User $actor): array
    {
        $this->ledger->lockArticles([$articleId]);
        $onHand = $this->ledger->snapshot([$articleId])[$articleId]['on_hand'] ?? 0;
        // Goods with a job or another order are not on the shelf but still in the books; they are booked off later (ADR 0180).
        $offShelf = $this->shelfGoods->counting([$articleId => ['counted' => $actual * Quantity::SCALE, 'on_hand' => $onHand]], $orderId)[$articleId] ?? null;
        $after = $actual * Quantity::SCALE + ($offShelf['quantity'] ?? 0);
        $delta = $after - $onHand;
        if ($delta !== 0) {
            try {
                $this->ledger->book($articleId, $delta, StockMovement::CORRECTION, StockMovement::PICKER_SOURCE.$orderNumber, $offShelf === null ? '' : StockText::get('off_shelf_note', ['counted' => $actual, 'goods' => $offShelf['text']]), $actor);
            } catch (StockException $error) {
                throw new ShipmentRefused(409, 'article_refused', ['article_id' => $articleId], message: $error->getMessage());
            }
        }

        return ['before' => intdiv($onHand, Quantity::SCALE), 'after' => intdiv($after, Quantity::SCALE)];
    }
}
