<?php

namespace App\Domains\Stock;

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
    ) {}

    public function snapshot(array $articleIds): array
    {
        $snapshot = [];
        foreach ($this->ledger->snapshot($articleIds) as $articleId => $row) {
            $snapshot[$articleId] = ['on_hand' => max(0, intdiv($row['on_hand'], Quantity::SCALE)), 'location' => $row['location']];
        }

        return $snapshot;
    }

    public function routeOrder(): array
    {
        return $this->locations->routeOrder();
    }

    public function issue(string $orderId, string $orderNumber, array $picked, array $remaining, ?User $actor): void
    {
        $this->ledger->lockArticles(array_keys($picked));
        $levels = $this->ledger->snapshot(array_keys($picked));
        $short = [];
        foreach ($picked as $articleId => $qty) {
            if ($qty * Quantity::SCALE > ($levels[$articleId]['on_hand'] ?? 0)) {
                $short[] = $articleId;
            }
        }
        if ($short !== []) {
            throw new ShipmentRefused(409, 'not_enough_stock', ['short' => $short]);
        }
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

    public function correct(string $articleId, int $actual, string $orderNumber, ?User $actor): array
    {
        $this->ledger->lockArticles([$articleId]);
        $onHand = $this->ledger->snapshot([$articleId])[$articleId]['on_hand'] ?? 0;
        $delta = $actual * Quantity::SCALE - $onHand;
        if ($delta !== 0) {
            try {
                $this->ledger->book($articleId, $delta, StockMovement::CORRECTION, 'bestelling:'.$orderNumber, '', $actor);
            } catch (StockException $error) {
                throw new ShipmentRefused(409, 'article_refused', ['article_id' => $articleId], message: $error->getMessage());
            }
        }

        return ['before' => intdiv($onHand, Quantity::SCALE), 'after' => $actual];
    }
}
