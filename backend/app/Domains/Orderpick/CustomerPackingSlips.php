<?php

namespace App\Domains\Orderpick;

use App\Domains\Webshop\Orders\FulfilmentSlips;
use Illuminate\Container\Attributes\Bind;

/**
 * The customer's own packing slip of a dropshipping order (ADR 0083): it goes in the parcel instead of ours. The domain
 * Webshop owns the slips and implements this interface (FulfilmentSlips).
 */
#[Bind(FulfilmentSlips::class)]
interface CustomerPackingSlips
{
    /**
     * The customer's PDF for a parcel of this order, or null when the order has none (then our own packing slip is
     * made). Taking it marks the slip as printed: the customer can no longer change it.
     */
    public function forParcel(string $orderId): ?string;
}
