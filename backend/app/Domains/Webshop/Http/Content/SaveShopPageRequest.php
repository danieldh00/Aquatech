<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Webshop\Content\ContentSanitizer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A page: title and blocks (or an old `body`). The blocks themselves and their HTML are cleaned by
 * ContentSanitizer::page.
 */
final class SaveShopPageRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:1000'],
            'seoTitle' => ['nullable', 'string', 'max:500'],
            'blocks' => ['sometimes', 'array'],
            'body' => ['sometimes', 'nullable', 'string', 'max:'.ContentSanitizer::MAX_HTML],
            'menu' => ['sometimes', 'boolean'],
            'footer' => ['sometimes', 'boolean'],
            'order' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:999'],
            'type' => ['sometimes', 'nullable', 'string', 'max:20'],
            'rubriek' => ['sometimes', 'nullable', 'string', 'max:30'],
            'intro' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'cover' => ['sometimes', 'nullable', 'string', 'max:200'],
            'publishedOn' => ['sometimes', 'nullable', 'string', 'max:10'],
            'codes' => ['sometimes', 'nullable', 'array', 'max:12'],
            'categories' => ['sometimes', 'nullable', 'array', 'max:6'],
            'column' => ['sometimes', 'nullable', 'string', 'max:20'],
            'seen' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
