<?php

namespace App\Domains\Webshop;

/**
 * Sets the brand and the temporary price change on the webshop terms of many articles at once (bulk edit in the
 * article list, Melding: TAK-0051). An article without terms gets a row with the defaults (not published). The same
 * rules as the article screen apply: the regular sale price never changes.
 */
final class BulkShopTerms
{
    /**
     * The brand and promo of each article as text for the check step; an article without terms has neither.
     *
     * @param  list<string>  $articleIds
     * @return array<string, array{brand: string|null, promo: array{kind: string, value: int, from: string|null, until: string|null}|null}>
     */
    public function current(array $articleIds): array
    {
        $result = [];
        foreach (ShopArticleTerms::query()->select(ShopArticleTerms::COLUMNS)->whereIn('article_id', $articleIds)->get() as $terms) {
            $promo = $terms->promo();
            $result[$terms->article_id] = [
                'brand' => $terms->brand,
                'promo' => $promo === null ? null : ['kind' => $promo->kind, 'value' => $promo->value, 'from' => $promo->from, 'until' => $promo->until],
            ];
        }

        return $result;
    }

    /**
     * Writes the given keys on the terms of these articles; a key that is absent stays as it is.
     *
     * @param  list<string>  $articleIds
     * @param  array{brand?: string|null, promo?: array{kind: string, value: int, from: string|null, until: string|null}|null}  $terms
     */
    public function apply(array $articleIds, array $terms): void
    {
        if ($articleIds === [] || $terms === []) {
            return;
        }
        $values = [];
        if (array_key_exists('brand', $terms)) {
            $values['brand'] = $terms['brand'];
        }
        if (array_key_exists('promo', $terms)) {
            $promo = $terms['promo'];
            $values['promo_kind'] = $promo['kind'] ?? null;
            $values['promo_value'] = $promo['value'] ?? null;
            $values['promo_from'] = $promo['from'] ?? null;
            $values['promo_until'] = $promo['until'] ?? null;
        }
        $existing = ShopArticleTerms::query()->whereIn('article_id', $articleIds)->pluck('article_id')->all();
        if ($existing !== []) {
            ShopArticleTerms::query()->whereIn('article_id', $existing)->update($values);
        }
        foreach (array_diff($articleIds, $existing) as $articleId) {
            $row = new ShopArticleTerms;
            $row->article_id = $articleId;
            foreach ($values as $column => $value) {
                $row->{$column} = $value;
            }
            $row->save();
        }
    }
}
