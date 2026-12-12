<?php

namespace App\Domains\Klanten;

use Illuminate\Support\Str;

/**
 * Read-only view on customers for other domains (webshop). Plain arrays, so no other domain holds a customer model
 * (ADR 0022, modulegrenzen).
 *
 * @phpstan-type PricingProfile array{id: string, name: string, group: string, wholesale: bool, wholesale_discount_bp: int}
 */
final class CustomerDirectory
{
    /**
     * What the price of a customer depends on: the group and, for a business customer, the wholesale mark and fixed
     * wholesale discount. Null for an unknown, archived or anonymised customer.
     *
     * @return PricingProfile|null
     */
    public function pricingProfile(string $customerId): ?array
    {
        $customer = Customer::query()
            ->select(['id', 'name', 'customer_group', 'wholesale', 'wholesale_discount_bp'])
            ->whereKey($customerId)
            ->whereNull('archived_at')
            ->whereNull('anonymized_at')
            ->first();
        if ($customer === null) {
            return null;
        }
        $business = $customer->customer_group === Customer::BUSINESS;

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'group' => $customer->customer_group,
            'wholesale' => $business && $customer->wholesale,
            'wholesale_discount_bp' => $business && $customer->wholesale ? $customer->wholesale_discount_bp : 0,
        ];
    }

    /** Whether this organisation has any customer yet (the take-over of old orders waits for them). */
    public function any(): bool
    {
        return Customer::query()->exists();
    }

    /**
     * Which of these customer ids exist (archived and anonymised ones too: an old order keeps its customer).
     *
     * @param  list<string>  $ids
     * @return array<string, true> the ids that exist, as keys
     */
    public function known(array $ids): array
    {
        $ids = array_values(array_filter($ids, static fn (string $id): bool => Str::isUuid($id)));
        if ($ids === []) {
            return [];
        }
        $known = [];
        foreach (Customer::query()->select(['id'])->whereIn('id', array_values(array_unique($ids)))->get() as $customer) {
            $known[$customer->id] = true;
        }

        return $known;
    }
}
