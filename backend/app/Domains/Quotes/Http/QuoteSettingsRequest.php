<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Team\SensitiveData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The quote settings: numbering, validity, rates, default texts and the mail.
 */
final class QuoteSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'number_prefix' => ['nullable', 'string', 'max:12', 'regex:/^[0-9A-Za-z._\/-]*$/'],
            'valid_days' => ['required', 'integer', 'min:1', 'max:365'],
            'hourly_rate_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'hourly_cost_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'min_margin_bp' => ['required', 'integer', 'min:0', 'max:10000'],
            'markup_bp' => ['required', 'integer', 'min:0', 'max:100000'],
            'vat_rate' => ['required', 'integer', 'in:0,9,21'],
            'call_out_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'intro' => ['nullable', 'string', 'max:4000'],
            'terms' => ['nullable', 'string', 'max:6000'],
            'mail_subject' => ['nullable', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'mail_text' => ['nullable', 'string', 'max:4000'],
            'deposit_invoice' => ['required', 'boolean'],
        ];

        // Someone who does not see an amount cannot change it either: what is sent is not used, the stored value stays.
        return SensitiveData::except($rules, $this->user(), 'quotes.settings');
    }
}
