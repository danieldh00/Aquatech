<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\ShippingSpecs;

/**
 * The shipping data of one article as JSON (Melding: TAK-0035): the own entries per unit (base unit with the weight
 * of the article, then one per packaging) and, per unit, what applies after the fallbacks.
 */
final class ArticleShippingData
{
    /**
     * @return array{article_id: string, inherits_from_group: bool, units: list<array<string, mixed>>}
     */
    public static function of(Article $article): array
    {
        $units = [['packaging_code' => null, 'name' => $article->unit, 'factor' => 1]];
        if (! $article->is_group) {
            foreach ($article->packagings as $packaging) {
                /** @var ArticlePackaging $packaging */
                $units[] = ['packaging_code' => strtoupper($packaging->code), 'name' => $packaging->name, 'factor' => $packaging->factor];
            }
        }

        return [
            'article_id' => $article->id,
            'inherits_from_group' => $article->group_id !== null,
            'units' => array_map(static fn (array $unit): array => [
                ...$unit,
                'own' => ShippingSpecs::own($article, $unit['packaging_code']),
                'applies' => ShippingSpecs::resolve($article, $unit['packaging_code']),
            ], $units),
        ];
    }
}
