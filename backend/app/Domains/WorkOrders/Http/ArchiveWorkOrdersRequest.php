<?php

namespace App\Domains\WorkOrders\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of ArchiveWorkOrdersController.
 */
final class ArchiveWorkOrdersRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['uuid'], 'restore' => ['nullable', 'boolean']];
    }
}
