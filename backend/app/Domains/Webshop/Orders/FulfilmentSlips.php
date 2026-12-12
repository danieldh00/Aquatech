<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Orderpick\CustomerPackingSlips;

/**
 * The customer's own packing slips for the orderpick app (ADR 0083): only for a dropshipping order.
 */
final class FulfilmentSlips implements CustomerPackingSlips
{
    public function __construct(private readonly OrderSlips $slips) {}

    public function forParcel(string $orderId): ?string
    {
        $dropshipping = WebOrder::query()->whereKey($orderId)->value('dropshipping');

        return $dropshipping === true ? $this->slips->forParcel($orderId) : null;
    }
}
