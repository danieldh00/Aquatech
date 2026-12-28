<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Changes the editable fields of an article. Code, kind and the kind of article (group or not) never change. `loaded`
 * holds the prices and the weight as the page got them, so a page that was left open never puts old ones back (Melding: TAK-0525).
 */
final class UpdateArticleRequest extends FormRequest
{
    /** The price fields of `loaded`. */
    private const array LOADED_PRICES = ['cost_price_cents', 'transport_cost_cents', 'sale_price_cents', 'business_price_cents', 'price_mode', 'price_factor'];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...ArticleFields::rules(),
            'loaded' => ['sometimes', 'array:'.implode(',', [...self::LOADED_PRICES, 'weight_grams'])],
            'loaded.price_mode' => ['nullable', 'string', 'max:20'],
            'loaded.price_factor' => ['nullable', 'numeric'],
            'loaded.*' => ['nullable'],
        ];
    }

    /** Whether a price or the weight of the article is no longer what the page loaded; false when the caller does not say what it loaded. */
    public function isStale(Article $article): bool
    {
        $loaded = $this->array('loaded');
        // Without the right to change prices nothing of them is written, and the page may not know them.
        $fields = ArticleFields::mayPrice($this) ? [...self::LOADED_PRICES, 'weight_grams'] : ['weight_grams'];
        foreach ($fields as $field) {
            if (array_key_exists($field, $loaded) && self::text($loaded[$field]) !== self::text($article->getAttribute($field))) {
                return true;
            }
        }

        return false;
    }

    /** A value as text to compare: 1.5 and "1.5000" are the same factor. */
    private static function text(mixed $value): string
    {
        return is_numeric($value) ? number_format((float) $value, 4, '.', '') : (is_string($value) ? $value : '');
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
                ArticleFields::check($this, $validator, $article->is_group, $article->id);
            },
        ];
    }

    public function article(): Article
    {
        $article = $this->route('article');
        assert($article instanceof Article);

        return $article;
    }
}
