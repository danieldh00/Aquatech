<?php

namespace App\Domains\Purchasing\Parcels;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The key of 17TRACK; empty removes it.
 */
final class SeventeenTrackRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['key' => ['present', 'nullable', 'string', 'max:120', 'regex:/^[\x21-\x7e]*$/']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['key' => 'sleutel'];
    }
}
