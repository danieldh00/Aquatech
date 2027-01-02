<?php

namespace App\Domains\Website\Seo;

use App\Domains\Website\Builder\Blocks;
use Illuminate\Foundation\Http\FormRequest;

/** A question for AI about one page: `again` asks for another proposal, `search` is what the user came for, `path` is the photo when it is about an alt text. */
final class SuggestRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $photo = $this->routeIs('website.seo.alt') ? ['required'] : ['prohibited'];

        return ['again' => ['boolean'], 'search' => ['nullable', 'string', 'max:200'], 'path' => [...$photo, 'string', 'max:255', 'regex:'.Blocks::IMAGE]];
    }
}
