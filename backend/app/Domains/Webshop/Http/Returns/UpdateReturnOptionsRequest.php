<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Returns\ReturnOptions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The cooling-off period of private customers: never shorter than the law gives.
 */
final class UpdateReturnOptionsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'cooling_off_days' => ['required', 'integer', 'min:'.ReturnOptions::MIN_COOLING_OFF_DAYS, 'max:'.ReturnOptions::MAX_COOLING_OFF_DAYS],
            'receipt_days' => ['required', 'integer', 'min:0', 'max:'.ReturnOptions::MAX_RECEIPT_DAYS],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['cooling_off_days' => 'bedenktijd (dagen)', 'receipt_days' => 'marge na verzending (dagen)'];
    }
}
