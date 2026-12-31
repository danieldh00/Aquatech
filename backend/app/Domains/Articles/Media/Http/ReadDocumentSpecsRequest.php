<?php

namespace App\Domains\Articles\Media\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Which empty fields to look for: the article (or some variants of the article group) and attributes of its category.
 * Ids that do not belong to the article are left out by ArticleSpecReading.
 */
final class ReadDocumentSpecsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'articles' => ['required', 'array', 'list', 'max:25'],
            'articles.*' => ['required', 'uuid'],
            'attributes' => ['required', 'array', 'list', 'max:150'],
            'attributes.*' => ['required', 'uuid'],
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(string $field): array
    {
        return array_values(array_filter($this->array($field), 'is_string'));
    }
}
