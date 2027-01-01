<?php

namespace App\Domains\Articles\SeriesVariants\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\SeriesVariants\SeriesVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The name of a variant as the PDF has it, for a main product.
 */
final class SeriesVariantRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:'.SeriesVariant::MAX_NAME, 'regex:/[\pL\d]/u']];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $article = $this->route('article');
            if (! $article instanceof Article || ! $article->is_group) {
                $validator->errors()->add('article', ArticleText::get('group_only'));
            }
        }];
    }

    public function name(): string
    {
        return $this->string('name')->squish()->toString();
    }
}
