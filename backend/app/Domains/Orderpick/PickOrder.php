<?php

namespace App\Domains\Orderpick;

use Carbon\CarbonImmutable;

/**
 * A webshop order as Orderpick sees it: what is needed to pick, ship and label it. Prices are not part of it.
 */
final readonly class PickOrder
{
    /**
     * @param  array<string, string|null>  $address  the delivery address of the order (only for packing slip and label)
     * @param  list<PickOrderLine>  $lines
     */
    public function __construct(
        public string $id,
        public string $number,
        public bool $pickable,
        public string $shippingMethod,
        public string $customerGroup,
        public CarbonImmutable $createdAt,
        public string $name,
        public string $email,
        public ?string $phone,
        public array $address,
        public array $lines,
        public bool $allowPartial = true,
        public ?CarbonImmutable $slipPrintedAt = null,
        public bool $dropshipping = false,
        public ?CarbonImmutable $pickingStartedAt = null,
        public ?string $pickingStartedBy = null,
        public ?CarbonImmutable $pickedAt = null,
    ) {}

    public function pickup(): bool
    {
        return $this->shippingMethod === 'ophalen';
    }
}
