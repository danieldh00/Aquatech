<?php

namespace App\Domains\Suppliers;

/**
 * What other domains may know about suppliers (ADR 0023): the domain Articles links articles to suppliers and reads
 * their price factor through this service, never through the models.
 */
final class SupplierDirectory
{
    /**
     * Id, name and whether the supplier is archived, ordered by name: for choice lists.
     *
     * @return list<array{id: string, name: string, archived: bool, price_factor: string|null}>
     */
    public function choices(): array
    {
        $choices = [];
        foreach (Supplier::query()->select(['id', 'name', 'archived_at', 'price_factor'])->orderBy('name')->get() as $supplier) {
            $choices[] = [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'archived' => $supplier->archived_at !== null,
                'price_factor' => $supplier->price_factor,
            ];
        }

        return $choices;
    }

    /**
     * The ids of the given list that exist in this organisation.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function existing(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return array_values(array_filter(
            Supplier::query()->whereIn('id', $ids)->pluck('id')->all(),
            is_string(...),
        ));
    }

    /** The own delivery location this supplier delivers to (Melding: TAK-0651), or null for the general default. */
    public function deliveryLocation(string $id): ?string
    {
        $location = Supplier::query()->whereKey($id)->value('delivery_location_id');

        return is_string($location) ? $location : null;
    }

    /** A location went out of use: its suppliers follow the general default again. */
    public function forgetDeliveryLocation(string $locationId): void
    {
        Supplier::query()->where('delivery_location_id', $locationId)->update(['delivery_location_id' => null]);
    }

    /**
     * Supplier id to name, for the given ids.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $names = [];
        foreach (Supplier::query()->select(['id', 'name'])->whereIn('id', $ids)->get() as $supplier) {
            $names[$supplier->id] = $supplier->name;
        }

        return $names;
    }

    /**
     * Supplier id to its price factor, only suppliers that have one. An archived supplier keeps counting while it is
     * still the preferred supplier of an article.
     *
     * @return array<string, string>
     */
    public function factors(): array
    {
        $factors = [];
        foreach (Supplier::query()->select(['id', 'price_factor'])->whereNotNull('price_factor')->get() as $supplier) {
            if ($supplier->price_factor !== null) {
                $factors[$supplier->id] = $supplier->price_factor;
            }
        }

        return $factors;
    }

    /**
     * Replaces the price factors of all suppliers: the given ones get their factor, every other supplier none.
     *
     * @param  array<string, string>  $factors  supplier id to factor
     */
    public function setFactors(array $factors): void
    {
        Supplier::query()->whereNotNull('price_factor')->whereNotIn('id', array_keys($factors))->update(['price_factor' => null]);
        foreach ($factors as $id => $factor) {
            Supplier::query()->whereKey($id)->update(['price_factor' => $factor]);
        }
    }

    /**
     * Name, archive state and default purchase discount of one supplier, or null when it does not exist (domain
     * Purchasing: price lists).
     *
     * @return array{id: string, name: string, archived: bool, default_discount_pct: string|null}|null
     */
    public function find(string $id): ?array
    {
        $supplier = Supplier::query()->select(['id', 'name', 'archived_at', 'default_discount_pct'])->find($id);
        if ($supplier === null) {
            return null;
        }

        return ['id' => $supplier->id, 'name' => $supplier->name, 'archived' => $supplier->archived_at !== null, 'default_discount_pct' => $supplier->default_discount_pct];
    }

    /**
     * Who gets a purchase order by mail (domain Purchasing, Melding: TAK-0022): the order address, else the general
     * address, with the contact name, customer number, country and language (nl, en, de) of the supplier. Null when the supplier does not exist.
     *
     * @return array{id: string, name: string, contact_name: string, email: string, order_email: string, customer_no: string, country: string, address: string, postal_code: string, city: string, language: string|null, archived: bool}|null
     */
    public function contact(string $id): ?array
    {
        $supplier = Supplier::query()->select(['id', 'name', 'contact_name', 'email', 'order_email', 'customer_no', 'country', 'language', 'archived_at', 'address', 'postal_code', 'city'])->find($id);
        if ($supplier === null) {
            return null;
        }

        return [
            'id' => $supplier->id, 'name' => $supplier->name, 'contact_name' => $supplier->contact_name, 'email' => $supplier->email,
            'order_email' => $supplier->order_email, 'customer_no' => $supplier->customer_no,
            'address' => $supplier->address, 'postal_code' => $supplier->postal_code, 'city' => $supplier->city,
            'country' => $supplier->country, 'language' => $supplier->language, 'archived' => $supplier->archived_at !== null,
        ];
    }
}
