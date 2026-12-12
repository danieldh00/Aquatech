<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticleText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * The old numbers of an article (the list replaces the old one). An old number is never an article code and belongs
 * to one article.
 */
final class UpdateAliasesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'aliases' => ['present', 'array', 'max:50'],
            'aliases.*' => ['required', 'string', 'max:40'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $seen = [];
                foreach ($this->aliases() as $alias) {
                    $lower = Str::lower($alias);
                    if (isset($seen[$lower])) {
                        $validator->errors()->add('aliases', ArticleText::get('alias_double', ['alias' => $alias]));

                        return;
                    }
                    $seen[$lower] = true;
                }
                $lowers = array_keys($seen);
                if ($lowers === []) {
                    return;
                }
                $placeholders = implode(',', array_fill(0, count($lowers), '?'));
                $code = Article::query()->whereRaw("lower(code) in ({$placeholders})", $lowers)->value('code');
                $other = ArticleAlias::query()->where('article_id', '!=', $this->article()->id)->whereRaw("lower(alias) in ({$placeholders})", $lowers)->value('alias');
                $taken = is_string($code) ? $code : (is_string($other) ? $other : null);
                if ($taken !== null) {
                    $validator->errors()->add('aliases', ArticleText::get('alias_taken', ['alias' => $taken]));
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    public function aliases(): array
    {
        $aliases = [];
        foreach ($this->array('aliases') as $alias) {
            if (is_string($alias) && trim($alias) !== '') {
                $aliases[] = trim($alias);
            }
        }

        return $aliases;
    }

    public function article(): Article
    {
        $article = $this->route('article');
        assert($article instanceof Article);

        return $article;
    }
}
