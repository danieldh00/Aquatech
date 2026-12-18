<?php

namespace App\Domains\Purchasing\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of ListSupplierPacksController.
 */
final class ListSupplierPacksRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['article_id' => ['required', 'uuid']];
    }
}
