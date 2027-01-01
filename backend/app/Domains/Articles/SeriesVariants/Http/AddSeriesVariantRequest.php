<?php

namespace App\Domains\Articles\SeriesVariants\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Http\ArticleFields;
use App\Domains\Articles\SeriesVariants\VariantTitle;

/**
 * "Toevoegen" of a variant from a PDF: its name there, and the article name and option value that the employee checked.
 */
final class AddSeriesVariantRequest extends SeriesVariantRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'title' => ['required', 'string', 'max:'.ArticleFields::NAME_MAX, 'not_regex:'.VariantTitle::MARK],
            'value' => ['required', 'string', 'max:'.ArticleFields::VALUE_MAX, 'not_regex:'.VariantTitle::MARK],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => ArticleText::get('series_title_missing'),
            'value.required' => ArticleText::get('series_value_missing'),
            'title.not_regex' => ArticleText::get('series_mark_left'),
            'value.not_regex' => ArticleText::get('series_mark_left'),
        ];
    }

    public function title(): string
    {
        return $this->string('title')->squish()->toString();
    }

    public function value(): string
    {
        return $this->string('value')->squish()->toString();
    }
}
