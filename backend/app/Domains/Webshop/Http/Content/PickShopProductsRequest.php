<?php

namespace App\Domains\Webshop\Http\Content;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Search for articles to put in a block, or look up the chosen ones by code.
 */
final class PickShopProductsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:80'],
            'codes' => ['sometimes', 'array', 'max:20'],
            'codes.*' => ['string', 'max:40'],
        ];
    }
}
