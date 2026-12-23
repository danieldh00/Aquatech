<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Bulk\BulkPrices;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Bulk change of purchase price, sale price or factor on a selection: per field "set to", "raise by" or "lower by", an
 * amount in cents or a percentage. Used for the preview and for the real change; the same input gives the same plan.
 */
final class BulkPricesRequest extends FormRequest
{
    private const array FIELDS = ['cost', 'sale', 'factor'];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'ids' => ['required', 'array', 'min:1', 'max:'.BulkPrices::MAX],
            'ids.*' => ['required', 'uuid', 'distinct'],
            'cost_effective_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'basis' => ['nullable', 'string', 'size:64'],
        ];
        foreach (self::FIELDS as $field) {
            $rules[$field] = ['nullable', 'array'];
            $rules["{$field}.mode"] = ["required_with:{$field}", 'string', Rule::in(BulkPrices::MODES)];
            $rules["{$field}.unit"] = ['nullable', 'string', Rule::in(['amount', 'pct'])];
            $rules["{$field}.value"] = ["required_with:{$field}", 'numeric', 'gt:0', 'max:10000000000'];
        }

        return $rules;
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $changes = $this->changes();
                if ($changes === []) {
                    $validator->errors()->add('cost', ArticleText::get('bulkprice_none'));

                    return;
                }
                if (isset($changes['sale'], $changes['factor'])) {
                    $validator->errors()->add('factor', ArticleText::get('bulkprice_both'));

                    return;
                }
                foreach ($changes as $field => $spec) {
                    if ($spec['unit'] === 'pct' && $spec['mode'] === 'lower' && (float) $spec['value'] >= 100) {
                        $validator->errors()->add($field, ArticleText::get('bulkprice_zero'));
                    }
                    if ($field !== 'factor' && $spec['unit'] === 'amount' && ! ctype_digit($spec['value'])) {
                        $validator->errors()->add($field, ArticleText::get('bulkprice_zero'));
                    }
                }
            },
        ];
    }

    /** The date the new purchase price takes effect (Y-m-d), or null for at once. Only meant with a purchase price change. */
    public function costEffectiveOn(): ?string
    {
        $date = $this->input('cost_effective_on');

        return is_string($date) && $date !== '' && $this->input('cost') !== null ? $date : null;
    }

    /** The mark of the prices in the preview, or null when the caller does not send it. */
    public function basis(): ?string
    {
        $basis = $this->input('basis');

        return is_string($basis) && $basis !== '' ? $basis : null;
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_values(array_filter($this->array('ids'), is_string(...)));
    }

    /**
     * The chosen changes; "set to" always counts as an amount.
     *
     * @return array<string, array{mode: string, unit: string, value: string}>
     */
    public function changes(): array
    {
        $changes = [];
        foreach (self::FIELDS as $field) {
            $spec = $this->input($field);
            if (! is_array($spec) || ! is_string($spec['mode'] ?? null) || ! is_scalar($spec['value'] ?? null)) {
                continue;
            }
            $unit = is_string($spec['unit'] ?? null) ? $spec['unit'] : 'amount';
            $changes[$field] = ['mode' => $spec['mode'], 'unit' => $spec['mode'] === 'set' ? 'amount' : $unit, 'value' => (string) $spec['value']];
        }

        return $changes;
    }
}
