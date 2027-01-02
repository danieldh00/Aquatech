<?php

namespace App\Domains\Purchasing\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of ListOrderQuantitiesController. At most 100 articles, so the address stays short enough for every proxy.
 */
final class ListOrderQuantitiesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['article_ids' => ['required', 'array', 'list', 'max:100'], 'article_ids.*' => ['required', 'uuid']];
    }
}
