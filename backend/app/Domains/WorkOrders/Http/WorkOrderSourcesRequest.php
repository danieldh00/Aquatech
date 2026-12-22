<?php

namespace App\Domains\WorkOrders\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The search in the quotes or sales orders a work order can be made from.
 */
final class WorkOrderSourcesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:100']];
    }
}
