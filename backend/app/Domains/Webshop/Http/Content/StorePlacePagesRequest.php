<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Webshop\Content\ContentSanitizer;
use Illuminate\Foundation\Http\FormRequest;

/** The names of the places that each get a page. */
final class StorePlacePagesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'names' => ['required', 'array', 'list', 'min:1', 'max:'.ContentSanitizer::MAX_PAGES],
            'names.*' => ['required', 'string', 'max:60'],
        ];
    }

    /**
     * The names, each once.
     *
     * @return list<string>
     */
    public function names(): array
    {
        /** @var list<string> $names */
        $names = $this->validated('names');

        return array_values(array_unique(array_map(static fn (string $name): string => ContentSanitizer::seoText($name, 60), $names)));
    }
}
