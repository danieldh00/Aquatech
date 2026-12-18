<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Returns\WebReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input rules of ListReturnsController.
 */
final class ListReturnsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(WebReturn::STATUSES)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
            'offset' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ];
    }
}
