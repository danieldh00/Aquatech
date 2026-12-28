<?php

namespace App\Domains\Invoices\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Whether the invoice was handed over on paper, and the day until which it gets no payment reminder (empty = no pause).
 */
final class InvoiceFollowUpRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'handed_over' => [Rule::requiredIf(! $this->has('no_reminder_until')), 'boolean'],
            // At most a year: a mistyped year would switch the reminders of this invoice off for good.
            'no_reminder_until' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:+1 year'],
        ];
    }
}
