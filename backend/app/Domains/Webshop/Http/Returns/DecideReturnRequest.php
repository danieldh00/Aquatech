<?php

namespace App\Domains\Webshop\Http\Returns;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of DecideReturnController.
 */
final class DecideReturnRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'approve' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
            'lines' => ['nullable', 'array', 'max:200'],
            'lines.*.line_id' => ['required', 'uuid', 'distinct'],
            'lines.*.qty' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
