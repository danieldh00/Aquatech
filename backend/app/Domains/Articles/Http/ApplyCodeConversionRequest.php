<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Conversion\CodeConversion;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The confirmed lines of a code conversion.
 */
final class ApplyCodeConversionRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:'.CodeConversion::MAX_ROWS],
            'rows.*.id' => ['required', 'uuid'],
            'rows.*.sub_group_id' => ['present', 'nullable', 'string', 'max:40'],
            'rows.*.diameter' => ['nullable', 'string', 'max:10'],
            'rows.*.thread' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return list<array{id: string, sub_group_id: string, diameter: string, thread: string}>
     */
    public function lines(): array
    {
        $lines = [];
        foreach ($this->array('rows') as $row) {
            if (! is_array($row)) {
                continue;
            }
            $lines[] = [
                'id' => is_string($row['id'] ?? null) ? $row['id'] : '',
                'sub_group_id' => is_string($row['sub_group_id'] ?? null) ? $row['sub_group_id'] : '',
                'diameter' => is_string($row['diameter'] ?? null) ? $row['diameter'] : '',
                'thread' => is_string($row['thread'] ?? null) ? $row['thread'] : '',
            ];
        }

        return $lines;
    }
}
