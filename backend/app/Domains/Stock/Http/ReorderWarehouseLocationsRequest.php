<?php

namespace App\Domains\Stock\Http;

use Illuminate\Foundation\Http\FormRequest;

/** The warehouse locations in their new order (ids, at most 500). */
final class ReorderWarehouseLocationsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['required', 'uuid']];
    }
}
