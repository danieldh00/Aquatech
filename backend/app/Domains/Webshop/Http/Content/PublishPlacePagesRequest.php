<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Webshop\Content\ContentSanitizer;
use Illuminate\Foundation\Http\FormRequest;

/** The place pages to publish, by their name in the address. */
final class PublishPlacePagesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'slugs' => ['required', 'array', 'list', 'min:1', 'max:'.ContentSanitizer::MAX_PAGES],
            'slugs.*' => ['required', 'string', 'max:80'],
        ];
    }

    /**
     * @return list<string>
     */
    public function slugs(): array
    {
        /** @var list<string> */
        return $this->validated('slugs');
    }
}
