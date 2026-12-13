<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The "Past bij" list of an article (replaces the old list). Only the article group or a loose article carries links,
 * and it links only to such articles of the same organisation.
 */
final class UpdateRelatedRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'related' => ['present', 'array', 'max:'.RelatedResponse::MAX_LINKS],
            'related.*' => ['required', 'uuid', 'distinct'],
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
                $article = $this->article();
                if ($article->group_id !== null) {
                    $validator->errors()->add('related', ArticleText::get('related_sub_item'));

                    return;
                }
                $ids = $this->ids();
                if (in_array($article->id, $ids, true)) {
                    $validator->errors()->add('related', ArticleText::get('related_self'));

                    return;
                }
                if ($ids !== [] && Article::query()->whereIn('id', $ids)->whereNull('group_id')->count() !== count($ids)) {
                    $validator->errors()->add('related', ArticleText::get('related_unknown'));
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        $ids = [];
        foreach ($this->array('related') as $id) {
            if (is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function article(): Article
    {
        $article = $this->route('article');
        assert($article instanceof Article);

        return $article;
    }
}
