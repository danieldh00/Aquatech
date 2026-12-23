<?php

namespace App\Domains\Quotes\Installation;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Articles\InstallationTimes;
use App\Domains\PriceAgreements\CustomerPrices;
use App\Domains\Stock\StockDirectory;
use App\Domains\Webshop\Promo;

/**
 * What a quote needs to know of an article for one customer: code, name, unit, VAT, the price of that customer (ADR 0150;
 * the surcharge only for an Installatie quote), the installation time and the main category to group by.
 *
 * @phpstan-import-type Part from InstallationInput
 *
 * @phpstan-type Fact array{id: string, code: string, name: string, unit: string, unit_price_cents: int, vat_rate: int, minutes_hundredths: int|null, category: string|null}
 */
final class ArticleFacts
{
    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly CustomerPrices $prices,
        private readonly InstallationTimes $times,
        private readonly StockDirectory $stock,
    ) {}

    /**
     * Free stock in whole units per article (Melding: TAK-0361), so the quote shows what still has to be ordered.
     *
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    public function stock(array $ids): array
    {
        return $this->stock->available($ids);
    }

    /**
     * Per article id; an article that cannot be sold is left out.
     *
     * @param  list<string>  $ids
     * @return array<string, Fact>
     */
    public function of(array $ids, ?string $customerId, bool $withSurcharge): array
    {
        $articles = $this->articles->orderable(array_values(array_unique($ids)));
        if ($articles === []) {
            return [];
        }
        $prices = $this->prices->forArticles($customerId, $articles, Promo::today(), $withSurcharge);
        $times = $this->times->forArticles(array_column($articles, 'id'));
        $categories = $this->articles->categories();
        $facts = [];
        foreach ($articles as $article) {
            $facts[$article['id']] = [
                'id' => $article['id'], 'code' => $article['code'], 'name' => $article['name'], 'unit' => $article['unit'],
                'unit_price_cents' => $prices[$article['id']] ?? $article['sale_price_cents'], 'vat_rate' => $article['vat_rate'],
                'minutes_hundredths' => $times[$article['id']]['minutes_hundredths'] ?? null,
                'category' => self::mainCategory($article['category_id'], $categories),
            ];
        }

        return $facts;
    }

    /**
     * Parts with the price of the customer; a price that was typed stays.
     *
     * @param  list<Part>  $parts
     * @return list<Part>
     */
    public function priced(array $parts, ?string $customerId): array
    {
        $facts = $this->of(array_values(array_filter(array_column($parts, 'article_id'), is_string(...))), $customerId, true);

        return array_map(static function (array $part) use ($facts): array {
            $fact = $part['article_id'] === null || $part['price_manual'] ? null : ($facts[$part['article_id']] ?? null);

            return $fact === null ? $part : [...$part, 'unit_price_cents' => $fact['unit_price_cents']];
        }, $parts);
    }

    /**
     * @param  array<string, array{id: string, parent_id: string|null, name: string, level: int, sort: int}>  $categories
     */
    private static function mainCategory(?string $id, array $categories): ?string
    {
        $name = null;
        for ($steps = 0; $id !== null && isset($categories[$id]) && $steps < 10; $steps++) {
            $name = $categories[$id]['name'];
            $id = $categories[$id]['parent_id'];
        }

        return $name;
    }
}
