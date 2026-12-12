<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Debtor;

/**
 * The fields of a debtor the API returns. Never the whole model.
 */
final class DebtorData
{
    /**
     * @return array{id: string, number: int, name: string, contact: string|null, address: string|null, email: string|null, phone: string|null, vat_number: string|null, customer_id: string|null, source: string, source_label: string, created_at: string|null, updated_at: string|null}
     */
    public static function from(Debtor $debtor): array
    {
        return [
            'id' => $debtor->id,
            'number' => $debtor->number,
            'name' => $debtor->name,
            'contact' => $debtor->contact,
            'address' => $debtor->address,
            'email' => $debtor->email,
            'phone' => $debtor->phone,
            'vat_number' => $debtor->vat_number,
            'customer_id' => $debtor->customer_id,
            'source' => $debtor->source,
            'source_label' => Debtor::SOURCES[$debtor->source] ?? $debtor->source,
            'created_at' => $debtor->created_at?->toIso8601ZuluString(),
            'updated_at' => $debtor->updated_at?->toIso8601ZuluString(),
        ];
    }
}
