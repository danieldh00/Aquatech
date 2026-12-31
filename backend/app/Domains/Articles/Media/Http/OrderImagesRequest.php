<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Media\ArticleMedia;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The pictures of an article in the order wanted; one id alone makes that picture the main one.
 */
final class OrderImagesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'list', 'min:1', 'max:'.ArticleMedia::MAX_IMAGES],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        $ids = $this->validated('ids');

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }
}
