<?php

namespace App\Domains\Purchasing\CustomerOrders;

use App\Domains\Webshop\Orders\PurchasingOrderSource;
use Illuminate\Container\Attributes\Bind;

/**
 * The customer orders the purchasing side needs for a supplier delivery (Melding: TAK-0022, ADR 0128): what is still to
 * deliver per article, the delivery address and who the customer is. The domain Webshop implements it.
 *
 * @phpstan-type SourceAddress array{name: string, street: string, postcode: string, city: string, country: string}
 * @phpstan-type SourceLine array{article_id: string, code: string, name: string, open_units: int}
 * @phpstan-type SourceOrder array{id: string, number: string, name: string, email: string, pickup: bool, cancelled: bool, address: SourceAddress, lines: list<SourceLine>}
 */
#[Bind(PurchasingOrderSource::class)]
interface CustomerOrderSource
{
    /**
     * The order with per line the quantity still to deliver in the base unit of the article (ordered minus shipped,
     * times the packaging), or null when it does not exist in this tenant.
     *
     * @return SourceOrder|null
     */
    public function find(string $orderId): ?array;

    /**
     * The number and the delivery address of an order, or null when it does not exist in this tenant.
     *
     * @return array{number: string, address: SourceAddress}|null
     */
    public function delivery(string $orderId): ?array;

    /**
     * Order numbers by id, for lists.
     *
     * @param  list<string>  $orderIds
     * @return array<string, string>
     */
    public function numbers(array $orderIds): array;
}
