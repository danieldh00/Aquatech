<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Specifications\SpecAttribute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The own attribute rows of a category: every row the category sets itself (a new attribute, or an inherited one with
 * other settings). Rows that are left out no longer apply there; an inherited one then follows the parent again.
 *
 * @phpstan-type OwnRow array{spec_attribute_id: string, position: int, required: bool, filter: bool, filter_position: int, filter_mode: string, filter_step: float|null}
 */
final class UpdateCategorySpecsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'rows' => ['present', 'array', 'max:150'],
            'rows.*.spec_attribute_id' => ['required', 'uuid', 'distinct'],
            'rows.*.position' => ['required', 'integer', 'min:0', 'max:10000'],
            'rows.*.required' => ['nullable', 'boolean'],
            'rows.*.filter' => ['nullable', 'boolean'],
            'rows.*.filter_position' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'rows.*.filter_mode' => ['nullable', 'string', 'in:range,steps'],
            'rows.*.filter_step' => ['nullable', 'numeric', 'gt:0', 'max:1000000000'],
        ];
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
                $ids = array_map(static fn (array $row): string => $row['spec_attribute_id'], $this->rows());
                $known = SpecAttribute::query()->whereIn('id', $ids)->pluck('type', 'id')->all();
                foreach ($this->rows() as $index => $row) {
                    if (! isset($known[$row['spec_attribute_id']])) {
                        $validator->errors()->add("rows.$index.spec_attribute_id", ArticleText::get('spec_attribute_unknown'));
                    } elseif ($row['filter_mode'] === 'steps' && $row['filter_step'] === null && $known[$row['spec_attribute_id']] === SpecAttribute::NUMBER) {
                        $validator->errors()->add("rows.$index.filter_step", ArticleText::get('spec_step_required'));
                    }
                }
            },
        ];
    }

    /**
     * @return list<OwnRow>
     */
    public function rows(): array
    {
        $rows = [];
        foreach ((array) $this->input('rows', []) as $row) {
            $row = (array) $row;
            $step = $row['filter_step'] ?? null;
            $id = $row['spec_attribute_id'] ?? '';
            $rows[] = [
                'spec_attribute_id' => is_string($id) ? $id : '',
                'position' => self::whole($row['position'] ?? 0),
                'required' => filter_var($row['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'filter' => filter_var($row['filter'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'filter_position' => self::whole($row['filter_position'] ?? 0),
                'filter_mode' => ($row['filter_mode'] ?? 'range') === 'steps' ? 'steps' : 'range',
                'filter_step' => is_numeric($step) ? (float) $step : null,
            ];
        }

        return $rows;
    }

    private static function whole(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
