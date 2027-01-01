<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Articles\Specifications\SpecSchema;
use App\Domains\Articles\Specifications\SpecValueFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The own attribute rows of a category: every row the category sets itself (a new attribute, or an inherited one with
 * other settings), with an optional default value as typed (TAK-0629; empty = none). Rows that are left out no longer apply there; an inherited one then follows the parent again.
 *
 * @phpstan-type OwnRow array{spec_attribute_id: string, position: int, required: bool, filter: bool, filter_position: int, filter_mode: string, filter_step: float|null, default_values?: list<string>|null}
 */
final class UpdateCategorySpecsRequest extends FormRequest
{
    /** @var array<int, list<string>> The checked default values per row; a row without the field is not in here. */
    private array $defaults = [];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            // The switch "Pompcurve" (TAK-0637); without the field it stays as it is.
            'pump_curve' => ['sometimes', 'boolean'],
            'rows' => ['present', 'array', 'max:150'],
            'rows.*.spec_attribute_id' => ['required', 'uuid', 'distinct'],
            'rows.*.position' => ['required', 'integer', 'min:0', 'max:10000'],
            'rows.*.required' => ['nullable', 'boolean'],
            'rows.*.filter' => ['nullable', 'boolean'],
            'rows.*.filter_position' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'rows.*.filter_mode' => ['nullable', 'string', 'in:range,steps'],
            'rows.*.filter_step' => ['nullable', 'numeric', 'gt:0', 'max:1000000000'],
            'rows.*.default' => ['nullable', 'string', 'max:1000'],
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
                $known = SpecAttribute::query()->select(['id', 'name', 'type', 'unit', 'choices', 'multiple', 'customer_help'])->whereIn('id', $ids)->get()->keyBy('id');
                foreach ($this->rows() as $index => $row) {
                    $attribute = $known->get($row['spec_attribute_id']);
                    if ($attribute === null) {
                        $validator->errors()->add("rows.$index.spec_attribute_id", ArticleText::get('spec_attribute_unknown'));

                        continue;
                    }
                    if ($row['filter_mode'] === 'steps' && $row['filter_step'] === null && $attribute->type === SpecAttribute::NUMBER) {
                        $validator->errors()->add("rows.$index.filter_step", ArticleText::get('spec_step_required'));
                    }
                    if (($default = $this->typedDefault($index)) === null) {
                        continue;
                    }
                    $parsed = SpecValueFormat::parse(SpecSchema::attributeRow($attribute), $default);
                    if (isset($parsed['error'])) {
                        $validator->errors()->add("rows.$index.default", $attribute->name.': '.ArticleText::get($parsed['error']));
                    } else {
                        $this->defaults[$index] = $parsed['values'] ?? [];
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
        foreach (array_values((array) $this->input('rows', [])) as $index => $row) {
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
                // Without the field (an older open screen) the stored default stays.
                ...(isset($this->defaults[$index]) ? ['default_values' => $this->defaults[$index] === [] ? null : $this->defaults[$index]] : []),
            ];
        }

        return $rows;
    }

    /** The default as typed; null when the row does not have the field. */
    private function typedDefault(int $index): ?string
    {
        $row = (array) (array_values((array) $this->input('rows', []))[$index] ?? []);
        if (! array_key_exists('default', $row)) {
            return null;
        }

        return is_string($row['default']) ? $row['default'] : '';
    }

    private static function whole(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
