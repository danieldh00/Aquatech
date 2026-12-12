<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A status change by a staff member, with an optional reason (for a rejection).
 */
final class QuoteStatusRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(array_keys(Quote::STATUSES))],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
