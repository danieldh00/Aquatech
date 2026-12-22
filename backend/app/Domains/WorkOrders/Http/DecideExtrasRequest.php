<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\WorkOrderData;
use App\Domains\WorkOrders\WorkOrderExtras;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The decision of the administrator on lines of Meerwerk, with the quantity and price per line as he left them.
 *
 * @phpstan-import-type Decision from WorkOrderExtras
 */
final class DecideExtrasRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::in(WorkOrderExtras::DECISIONS)],
            'lines' => ['required', 'array', 'min:1', 'max:'.WorkOrderExtras::MAX_LINES],
            'lines.*' => ['array:id,quantity_hundredths,unit_price_cents'],
            'lines.*.id' => ['required', 'uuid', 'distinct'],
            'lines.*.quantity_hundredths' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
            'lines.*.unit_price_cents' => ['sometimes', 'integer', 'min:0', 'max:'.WorkOrderData::MAX_PRICE_CENTS],
        ];
    }

    /**
     * @return list<Decision>
     */
    public function decisions(): array
    {
        $lines = $this->input('lines');
        $clean = [];
        foreach (array_keys(is_array($lines) ? $lines : []) as $index) {
            $line = ['id' => $this->string("lines.$index.id")->toString()];
            foreach (['quantity_hundredths', 'unit_price_cents'] as $field) {
                if ($this->has("lines.$index.$field")) {
                    $line[$field] = $this->integer("lines.$index.$field");
                }
            }
            $clean[] = $line;
        }

        return $clean;
    }
}
