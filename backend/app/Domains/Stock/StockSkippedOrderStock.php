<?php

namespace App\Domains\Stock;

use App\Domains\Webshop\Orders\SkippedOrderStock;
use Illuminate\Support\Str;

/**
 * Frees the reservations of old webshop orders the order import skipped (ADR 0090), via the reservations of this domain.
 */
final class StockSkippedOrderStock implements SkippedOrderStock
{
    public function release(array $orderIds): int
    {
        $ids = array_values(array_unique(array_filter($orderIds, static fn (string $id): bool => Str::isUuid($id))));
        $freed = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            $deleted = StockReservation::query()->whereIn(Reservations::WEB_ORDER, $chunk)->delete();
            $freed += is_int($deleted) ? $deleted : 0;
        }

        return $freed;
    }
}
