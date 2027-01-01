<?php

namespace App\Domains\Website\Seo;

use Illuminate\Foundation\Http\FormRequest;

final class SitemapChoiceRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['choice' => ['required', 'string', 'in:show,ignore,undo']];
    }
}
