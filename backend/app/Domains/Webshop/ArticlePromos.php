<?php

namespace App\Domains\Webshop;

/**
 * The status of the temporary price change of articles, for other domains (the article list shows "Actie actief" or
 * "Aanpassing gepland", Melding: TAK-0013). One query for a whole page.
 */
final class ArticlePromos
{
    /**
     * Per article id with a promo: whether it lowers the price and its status today (gepland, actief or verlopen).
     *
     * @param  list<string>  $articleIds
     * @return array<string, array{lowered: bool, status: string}>
     */
    public function statusOf(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $today = Promo::today();
        $result = [];
        $rows = ShopArticleTerms::query()->select(ShopArticleTerms::COLUMNS)->whereIn('article_id', $articleIds)->whereNotNull('promo_kind')->get();
        foreach ($rows as $terms) {
            $promo = $terms->promo();
            if ($promo !== null) {
                $result[$terms->article_id] = ['lowered' => $promo->value < 0, 'status' => $promo->status($today)];
            }
        }

        return $result;
    }
}
