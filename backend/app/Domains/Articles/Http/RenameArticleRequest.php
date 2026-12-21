<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The new name of one article (Melding: TAK-0325): the same rules as the Naam field of the article form (not empty, at
 * most `ArticleFields::NAME_MAX` characters), with Dutch messages. The text is kept exactly as typed apart from the
 * spaces around it.
 */
final class RenameArticleRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['name' => ['present', 'nullable', 'string']];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $article = $this->route('article');
            if ($validator->errors()->isNotEmpty() || ! $article instanceof Article) {
                return;
            }
            $name = $this->name();
            if ($name === '') {
                $validator->errors()->add('name', ArticleText::get('name_missing'));
            } elseif (mb_strlen($name) > ArticleFields::NAME_MAX) {
                $validator->errors()->add('name', ArticleText::get('name_too_long', ['code' => $article->code, 'max' => ArticleFields::NAME_MAX]));
            }
        }];
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }
}
