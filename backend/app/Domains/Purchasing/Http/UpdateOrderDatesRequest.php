<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrderTimeline;
use Illuminate\Foundation\Http\FormRequest;

/** PUT /api/purchasing/orders/{order}/dates: the dates to change (each Y-m-d or empty) and an optional note. */
final class UpdateOrderDatesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dates' => ['required', 'array:'.implode(',', array_keys(PurchaseOrderTimeline::DATE_FIELDS))],
            'note' => ['nullable', 'string', 'max:500'],
            ...self::dateRules(),
        ];
    }

    /**
     * The rule per date field of a purchase order: a day between 2000 and 2100, or empty.
     *
     * @return array<string, list<string>>
     */
    public static function dateRules(): array
    {
        $rules = [];
        foreach (array_keys(PurchaseOrderTimeline::DATE_FIELDS) as $field) {
            $rules['dates.'.$field] = ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'];
        }

        return $rules;
    }
}
