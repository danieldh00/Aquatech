<?php

namespace App\Domains\Webshop\Http\Content;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The menu tree: a list of head categories with children. Names, slugs and depth are cleaned and limited by
 * ContentSanitizer::tree (strict).
 */
final class SaveShopMenuRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['roots' => ['required', 'array', 'max:10']];
    }
}
