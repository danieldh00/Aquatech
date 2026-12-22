<?php

namespace App\Domains\Webshop\Http\OnAccount;

use App\Domains\Klanten\Http\AdminOnly;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ordering on account of one customer: on or off and an optional maximum outstanding amount.
 */
final class UpdateOnAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return AdminOnly::may($this);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'allowed' => ['required', 'boolean'],
            'limit_cents' => ['present', 'nullable', 'integer:strict', 'min:0', 'max:100000000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['allowed' => 'op rekening betalen', 'limit_cents' => 'maximaal openstaand bedrag'];
    }
}
