<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Category;
use App\Domains\Articles\Transfer\ArticleSelection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Which articles go into the Excel file: a search term, a brand and a category, each optional (Melding: TAK-0674).
 */
final class ExportArticlesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:80'],
            'category_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->filled('category_id') && ! Category::query()->whereKey($this->string('category_id')->toString())->exists()) {
                $validator->errors()->add('category_id', ArticleText::get('category_invalid'));
            }
        }];
    }

    public function selection(): ArticleSelection
    {
        return new ArticleSelection($this->string('search')->trim()->toString(), $this->string('brand')->trim()->toString(), $this->string('category_id')->toString());
    }
}
