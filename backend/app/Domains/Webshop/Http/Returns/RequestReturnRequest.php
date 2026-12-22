<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Returns\WebReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A return asked through the shop or entered by staff: order lines with pieces, a reason from the list and an optional note.
 */
final class RequestReturnRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.line_id' => ['required', 'uuid', 'distinct'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:9999'],
            'reason' => ['required', 'string', Rule::in(WebReturn::REASONS)],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, int>
     */
    public function wanted(): array
    {
        $wanted = [];
        foreach ((array) $this->validated('lines') as $line) {
            if (is_array($line) && is_string($line['line_id'] ?? null) && is_int($line['qty'] ?? null)) {
                $wanted[strtolower($line['line_id'])] = $line['qty'];
            }
        }

        return $wanted;
    }
}
