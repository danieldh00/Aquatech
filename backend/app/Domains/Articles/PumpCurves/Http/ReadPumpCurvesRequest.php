<?php

namespace App\Domains\Articles\PumpCurves\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * For which articles to look for points: the article itself or sub-articles of the article group. Ids that do not belong to
 * the article are left out by ArticleSpecReading.
 */
final class ReadPumpCurvesRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'articles' => ['required', 'array', 'list', 'max:25'],
            'articles.*' => ['required', 'uuid'],
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_values(array_filter($this->array('articles'), 'is_string'));
    }
}
