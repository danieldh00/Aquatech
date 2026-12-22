<?php

namespace App\Domains\CustomerNotes\Http;

use App\Domains\CustomerNotes\CustomerNote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new customer note (Melding: TAK-0343): kind, text and optionally the colleague it is for. */
final class CustomerNoteRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(array_keys(CustomerNote::KINDS))],
            'body' => ['required', 'string', 'max:2000', 'regex:/\S/u'],
            'for_user_id' => ['nullable', 'uuid'],
        ];
    }
}
