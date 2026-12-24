<?php

namespace App\Domains\Webshop\Http\Content;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The start page (ADR 0177): its blocks and the texts for search engines. Only the shape is checked here; every value is
 * cleaned by HomeBlocks::clean.
 */
final class SaveShopHomeRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'blocks' => ['present', 'array'],
            'seoTitle' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:1000'],
            'seen' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
