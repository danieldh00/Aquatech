<?php

namespace App\Domains\Purchasing\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of ListCustomerOrdersController.
 */
final class ListCustomerOrdersRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['web_order_id' => ['nullable', 'uuid']];
    }
}
