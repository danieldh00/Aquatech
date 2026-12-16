<?php

namespace App\Domains\Stock\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A warehouse location code: short and free (40C-3), no leading or trailing spaces.
 */
final class WarehouseLocationRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:30', 'regex:/^[\p{L}\p{N}][\p{L}\p{N} ._-]*$/u']];
    }

    public function code(): string
    {
        return trim($this->string('code')->toString());
    }
}
