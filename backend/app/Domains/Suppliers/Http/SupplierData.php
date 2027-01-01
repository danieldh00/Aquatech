<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Suppliers\Supplier;

/**
 * The fields of a supplier the API returns. Never the whole model.
 */
final class SupplierData
{
    /**
     * Summary for the list.
     *
     * @return array<string, string|int|bool|null>
     */
    public static function summary(Supplier $supplier): array
    {
        return [
            'id' => $supplier->id,
            'name' => $supplier->name,
            'code' => $supplier->code,
            'contact_name' => $supplier->contact_name,
            'email' => $supplier->email,
            'phone' => $supplier->phone,
            'city' => $supplier->city,
            'archived' => $supplier->archived_at !== null,
        ];
    }

    /**
     * All fields with the contact persons (load `contacts` first).
     *
     * @return array<string, mixed>
     */
    public static function detail(Supplier $supplier): array
    {
        $fields = ['id' => $supplier->id];
        foreach (Supplier::FIELDS as $field) {
            $fields[$field] = $supplier->getAttribute($field);
        }
        $fields['delivery_location_id'] = $supplier->delivery_location_id;
        $fields['price_factor'] = $supplier->price_factor;
        $fields['vat_status'] = $supplier->vat_status;
        $fields['vat_checked_at'] = $supplier->vat_checked_at?->toIso8601ZuluString();
        $fields['vat_name'] = $supplier->vat_name;
        $fields['archived'] = $supplier->archived_at !== null;
        $fields['contacts'] = $supplier->contacts->map(fn ($contact): array => [
            'id' => $contact->id,
            'name' => $contact->name,
            'role' => $contact->role,
            'email' => $contact->email,
            'phone' => $contact->phone,
            'mobile' => $contact->mobile,
        ])->values()->all();

        return $fields;
    }
}
