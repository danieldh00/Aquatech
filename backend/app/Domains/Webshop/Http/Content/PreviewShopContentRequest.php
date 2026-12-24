<?php

namespace App\Domains\Webshop\Http\Content;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What the page editor shows while someone works on it: the start page, or a page with its address name. Only the shape
 * is checked here; the fields are cleaned the same way as on saving (ContentPreview).
 */
final class PreviewShopContentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'part' => ['required', 'string', 'in:home,page'],
            'slug' => ['required_if:part,page', 'nullable', 'string', 'max:80'],
            'fields' => ['required', 'array'],
            'fields.blocks' => ['present', 'array'],
        ];
    }

    /**
     * The fields of the page as sent, not cleaned yet.
     *
     * @return array<array-key, mixed>
     */
    public function fields(): array
    {
        $fields = $this->input('fields');

        return is_array($fields) ? $fields : [];
    }
}
