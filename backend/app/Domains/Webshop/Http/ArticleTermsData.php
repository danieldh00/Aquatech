<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\Promo;
use App\Domains\Webshop\ShopArticleTerms;

/**
 * The webshop terms of an article as the screen sees them, with the status of the promo today.
 */
final class ArticleTermsData
{
    /**
     * @param  array{id: string, description: string}|null  $group  The artikelgroep of a sub-article: what the shop uses when
     *                                                              the sub-article has none of its own (Melding: TAK-0463).
     * @return array<string, mixed>
     */
    public static function make(string $articleId, ?ShopArticleTerms $terms, ?array $group): array
    {
        $groupTerms = $group === null ? null : self::find($group['id']);
        $terms ??= new ShopArticleTerms;
        $promo = $terms->promo();

        return [
            'article_id' => $articleId,
            'published' => $terms->published,
            'promo' => $promo === null ? null : [
                'kind' => $promo->kind,
                'value' => $promo->value,
                'from' => $promo->from,
                'until' => $promo->until,
                'status' => $promo->status(Promo::today()),
            ],
            'pack_size' => $terms->pack_size,
            'min_qty' => $terms->min_qty,
            'price_tiers' => $terms->wholesale()->tiers,
            'brand' => $terms->brand ?? '',
            'seo_title' => $terms->seo_title ?? '',
            'seo_description' => $terms->seo_description ?? '',
            'keywords' => $terms->keywords ?? '',
            'inherited' => $group === null ? null : [
                'brand' => $groupTerms->brand ?? '',
                'seo_description' => $groupTerms->seo_description ?? '',
                'description' => $group['description'],
            ],
        ];
    }

    public static function find(string $articleId): ?ShopArticleTerms
    {
        return ShopArticleTerms::query()->select(ShopArticleTerms::COLUMNS)->where('article_id', $articleId)->first();
    }
}
