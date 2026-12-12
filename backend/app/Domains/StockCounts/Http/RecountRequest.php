<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\CountText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Lines to recount: chosen lines, or all lines above the threshold.
 */
final class RecountRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'line_ids' => ['nullable', 'array', 'max:20000'],
            'line_ids.*' => ['uuid'],
            'over_threshold' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && ! $this->overThreshold() && $this->lineIds() === []) {
                    $validator->errors()->add('line_ids', CountText::get('choose_lines'));
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    public function lineIds(): array
    {
        return array_values(array_filter((array) $this->input('line_ids', []), is_string(...)));
    }

    public function overThreshold(): bool
    {
        return $this->boolean('over_threshold');
    }
}
