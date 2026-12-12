<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\DeliveryRules;

/**
 * The delivery terms of one article as JSON (ADR 0083): its own rules and own lead time. What finally applies in the
 * shop (group, category) is in the webshop catalogue.
 */
final class ArticleDeliveryData
{
    /**
     * @return array{article_id: string, delivery_rules: list<array{method: string, min_qty: int, max_qty: int|null}>, lead_days_min: int|null, lead_days_max: int|null}
     */
    public static function of(Article $article): array
    {
        return [
            'article_id' => $article->id,
            'delivery_rules' => DeliveryRules::clean($article->delivery_rules),
            'lead_days_min' => $article->lead_days_min,
            'lead_days_max' => $article->lead_days_max,
        ];
    }
}
