<?php

namespace App\Domains\Webshop\Http\Orders;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of UpdateOrderCustomerEditController.
 */
final class UpdateOrderCustomerEditRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['allow' => ['required', 'boolean']];
    }
}
