<?php

namespace App\Domains\CustomerNotes;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonSheet;

/**
 * The internal notes about a customer under the AVG (Melding: TAK-0343, TAK-0188): they are part of the access
 * export, and erasing the customer deletes them (free text can hold anything the person said).
 */
final class CustomerNotePersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    public function tables(): array
    {
        return ['customer_notes'];
    }

    public function sheets(Customer $customer): array
    {
        $rows = [];
        foreach (CustomerNote::query()->with(['author', 'forUser'])->where('customer_id', $customer->id)->orderBy('created_at')->limit(self::EXPORT_LIMIT)->get() as $note) {
            $rows[] = [
                $note->created_at?->toDateTimeString(), CustomerNote::KINDS[$note->kind] ?? $note->kind, $note->body,
                $note->author?->name, $note->forUser?->name, $note->status === CustomerNote::HANDLED ? 'Afgehandeld' : 'Nieuw',
            ];
        }

        return [new PersonSheet('Klantnotities', ['Datum', 'Soort', 'Notitie', 'Van', 'Voor', 'Status'], $rows)];
    }

    public function blockers(Customer $customer): array
    {
        return [];
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return [];
    }

    public function anonymize(Customer $customer): array
    {
        return ['customer_notes' => CustomerNote::query()->where('customer_id', $customer->id)->delete()];
    }
}
