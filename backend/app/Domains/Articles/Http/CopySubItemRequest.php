<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Composition\ArticleComponent;
use Illuminate\Validation\Validator;

/**
 * A copy of a sub-article (Melding: TAK-0137): a new value for the options of its group, a name, a code and prices. The
 * code works as on the new-article screen: typed and unique, or built from the kind; it is never numbered automatically.
 * The route article is the sub-article that is copied; the group is the one it belongs to.
 */
final class CopySubItemRequest extends StoreSubItemRequest
{
    /** The sub-article that is copied. */
    public function source(): Article
    {
        $article = $this->route('article');
        assert($article instanceof Article);

        return $article;
    }

    /** The group of the copied sub-article; an article without group fails the validation first. */
    public function group(): Article
    {
        return $this->source()->articleGroup ?? $this->source();
    }

    /** A copy never gets an invented code: the user types it (or the kind builds it). */
    protected function proposedCode(Article $group): string
    {
        return '';
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->source()->group_id === null) {
                    $validator->errors()->add('article', ArticleText::get('copy_sub_only'));
                }
            },
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                if (ArticleFields::mayPrice($this) && $this->source()->price_mode === Article::PRICE_FACTOR && ! $this->filled('cost_price_cents')
                    && ! ArticleComponent::query()->where('article_id', $this->source()->id)->exists()) {
                    $validator->errors()->add('cost_price_cents', ArticleText::get('factor_needs_cost'));
                }
            },
            ...parent::after(),
        ];
    }
}
