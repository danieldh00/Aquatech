<?php

namespace App\Domains\Purchasing\Parcels;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A parcel as staff enters it: a pasted link or number, and what they set by hand (Melding: TAK-0649).
 */
final class ParcelRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'link' => ['present', 'nullable', 'string', 'max:'.TrackingLink::MAX],
            'number' => ['present', 'nullable', 'string', 'max:60'],
            'carrier' => ['present', 'nullable', 'string', 'in:'.implode(',', array_keys(Carriers::ALL))],
            'status' => ['present', 'nullable', 'string', 'in:'.implode(',', Parcel::MANUAL)],
            'expected_on' => ['present', 'nullable', 'date_format:Y-m-d', 'after:2020-01-01', 'before:2100-01-01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['number' => 'volgnummer', 'carrier' => 'vervoerder', 'expected_on' => 'verwachte datum'];
    }

    /**
     * @return array{link: string, number: string, carrier: string, status: string|null, expected_on: string|null}
     */
    public function parcel(): array
    {
        return [
            'link' => $this->string('link')->toString(), 'number' => $this->string('number')->toString(), 'carrier' => $this->string('carrier')->toString(),
            'status' => $this->filled('status') ? $this->string('status')->toString() : null, 'expected_on' => $this->filled('expected_on') ? $this->string('expected_on')->toString() : null,
        ];
    }
}
