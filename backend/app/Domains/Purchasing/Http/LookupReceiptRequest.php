<?php

namespace App\Domains\Purchasing\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of LookupReceiptController.
 */
final class LookupReceiptRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:200']];
    }
}
