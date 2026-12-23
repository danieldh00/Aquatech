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
            'title' => ['sometimes', 'nullable', 'string', 'max:80'],
            'trade_title' => ['sometimes', 'nullable', 'string', 'max:80'],
            'trade_intro' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'trade_terms' => ['sometimes', 'nullable', 'string', 'max:6000'],
            'trade_mail_subject' => ['sometimes', 'nullable', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'trade_mail_text' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'terms_line' => ['sometimes', 'nullable', 'string', 'max:500'],
            'trade_terms_line' => ['sometimes', 'nullable', 'string', 'max:500'],
            'departure_address' => ['sometimes', 'nullable', 'string', 'max:200'],
            'km_rate_cents' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'travel_rate_cents' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'day_hours_hundredths' => ['sometimes', 'integer', 'min:100', 'max:2400'],
            'installers_per_van' => ['sometimes', 'integer', 'min:1', 'max:9'],
            'default_installers' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'travel_in_day' => ['sometimes', 'boolean'],
            'helpers' => ['sometimes', 'array', 'max:20'],
            'helpers.*' => ['array:key,name,cost_rate_cents,tempo_pct'],
            'helpers.*.key' => ['nullable', 'string', 'max:40'],
            'helpers.*.name' => ['required', 'string', 'max:80'],
            'helpers.*.cost_rate_cents' => ['required', 'integer', 'min:0', 'max:1000000'],
            'helpers.*.tempo_pct' => ['required', 'integer', 'min:0', 'max:100'],
        ];

        // Someone who does not see an amount cannot change it either: what is sent is not used, the stored value stays.
        return SensitiveData::except($rules, $this->user(), 'quotes.settings');
    }
}
