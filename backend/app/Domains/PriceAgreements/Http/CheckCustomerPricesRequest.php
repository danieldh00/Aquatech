<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\PriceAgreements\CustomerPriceCheck;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Article codes for the check table on the customer card.
 */
final class CheckCustomerPricesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'codes' => ['required', 'array', 'min:1', 'max:'.CustomerPriceCheck::MAX_CODES],
            'codes.*' => ['required', 'string', 'max:60'],
        ];
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_values(array_filter((array) $this->input('codes', []), 'is_string'));
    }
}
