<?php

namespace App\Domains\Webshop\Http\Content;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The blocks of the start page. Only the shape is checked here; every value is cleaned by ContentSanitizer::site.
 */
final class SaveShopSiteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [];
        foreach (['notice', 'hero', 'banners', 'columns', 'quote', 'benefits', 'brands', 'business', 'contact', 'footer'] as $section) {
            $rules[$section] = ['sometimes', 'array'];
        }
        foreach (['banners', 'columns', 'benefits', 'brands'] as $section) {
            $rules[$section.'.items'] = ['sometimes', 'array', 'max:50'];
        }

        return $rules;
    }
}
