<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Invoices\InvoiceMath;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The choices: Visma article per revenue category, payment term for new customers, automatic and from which date.
 */
final class VismaSettingsRequest extends FormRequest
{
    private const string GUID = 'regex:/^[0-9a-fA-F-]{32,36}$/';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = [
            'articles' => ['present', 'array'],
            'terms_of_payment_id' => ['nullable', 'string', self::GUID],
            'auto_sync' => ['required', 'boolean'],
            'since' => ['nullable', 'date_format:Y-m-d'],
        ];
        foreach (array_keys(InvoiceMath::GROUPS) as $group) {
            foreach (InvoiceMath::VAT_RATES as $rate) {
                $rules['articles.'.InvoiceMath::key($group, $rate)] = ['nullable', 'string', self::GUID];
            }
        }

        return $rules;
    }
}
