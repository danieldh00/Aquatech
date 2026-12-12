<?php

namespace App\Domains\Purchasing;

/**
 * Stand-in until the domain Stock is connected: receiving is refused with a clear message and there are no stock
 * levels, so the purchase proposal stays empty.
 */
final class UnconnectedStockGateway implements StockGateway
{
    public function receive(array $lines, string $source, ?string $actorId): void
    {
        throw new PurchasingConflict('stock_unavailable', PurchasingText::get('stock_unavailable'));
    }

    public function levels(?array $articleIds): array
    {
        return [];
    }
}
