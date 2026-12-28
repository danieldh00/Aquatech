<?php

namespace App\Domains\PriceAgreements;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleDirectory;
use App\Domains\Klanten\Customer;
use App\Domains\Webshop\Promo;
use App\Domains\Webshop\ShopArticleTerms;
use Illuminate\Support\Facades\DB;

/**
 * The check table on the customer card (ADR 0150): for chosen articles the gross price, the price this customer pays,
 * which rule applied and the margin. Staff only: it shows surcharges and cost prices.
 *
 * @phpstan-type CheckLine array{article_id: string, code: string, name: string, gross_cents: int, price_cents: int, source: string, source_label: string, surcharge: bool, cost_cents: int|null, margin_bp: int|null, below_cost: bool}
 */
final class CustomerPriceCheck
{
    /** Most articles in one check. */
    public const int MAX_CODES = 50;

    public function __construct(
        private readonly PriceAgreementDirectory $directory,
        private readonly CustomerAgreements $agreements,
        private readonly ArticleDirectory $articleDirectory,
    ) {}

    /**
     * @param  list<string>  $codes
     * @return array{lines: list<CheckLine>, missing: list<string>}
     */
    public function check(Customer $customer, array $codes, string $today): array
    {
        $wanted = array_values(array_unique(array_map(fn (string $code): string => mb_strtoupper(trim($code)), $codes)));
        $ids = [];
        foreach (Article::query()->select(['id', 'code'])->whereIn(DB::raw('upper(code)'), $wanted)->where('is_group', false)->get() as $found) {
            $ids[mb_strtoupper($found->code)] = $found->id;
        }
        $articles = $this->agreements->articles(array_values($ids));
        $rules = $customer->customer_group === 'zakelijk'
            ? $this->directory->rulesFor($customer->id, $customer->price_group_id, $today)
            : CustomerPriceRules::none();
        $promos = $this->promos(array_keys($articles), $today);
        $categories = $this->articleDirectory->categories();

        $lines = [];
        $missing = [];
        foreach ($wanted as $code) {
            $id = $ids[$code] ?? null;
            $article = $id === null ? null : ($articles[$id] ?? null);
            if ($article === null) {
                $missing[] = $code;

                continue;
            }
            $gross = $article['sale_price_cents'];
            if ($customer->customer_group !== 'zakelijk') {
                $settled = ['price_cents' => $promos[$article['id']] ?? $gross, 'source' => isset($promos[$article['id']]) ? Resolution::PROMO : Resolution::NORMAL, 'surcharge' => false];
                $resolution = Resolution::normal();
            } else {
                $resolution = $rules->resolve($article['id'], $article['category_id'], $article['no_customer_discount'], $article['business_price_cents']);
                $settled = $resolution->settle($gross, $promos[$article['id']] ?? null);
            }
            $margin = CustomerAgreements::marginBp($settled['price_cents'], $article['landed_cost_cents']);
            $lines[] = [
                'article_id' => $article['id'],
                'code' => $article['code'],
                'name' => $article['name'],
                'gross_cents' => $gross,
                'price_cents' => $settled['price_cents'],
                'source' => $settled['source'],
                'source_label' => self::label($settled['source'], $resolution, $categories),
                'surcharge' => $settled['surcharge'],
                'cost_cents' => $article['landed_cost_cents'],
                'margin_bp' => $margin,
                'below_cost' => $article['landed_cost_cents'] !== null && $settled['price_cents'] < $article['landed_cost_cents'],
            ];
        }

        return ['lines' => $lines, 'missing' => $missing];
    }

    /**
     * The lowered private promo price per article, only where a promo is active and lower.
     *
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    private function promos(array $articleIds, string $today): array
    {
        if ($articleIds === []) {
            return [];
        }
        $prices = Article::query()->whereIn('id', $articleIds)->pluck('sale_price_cents', 'id')->all();
        $promos = [];
        foreach (ShopArticleTerms::query()->select(ShopArticleTerms::COLUMNS)->whereIn('article_id', $articleIds)->get() as $terms) {
            $price = $prices[$terms->article_id] ?? 0;
            $applied = Promo::apply(is_numeric($price) ? (int) $price : 0, $terms->promo(), $today);
            if ($applied['lowered']) {
                $promos[$terms->article_id] = $applied['price'];
            }
        }

        return $promos;
    }

    /**
     * The source in words for staff, for example "Prijsgroep (Beregening −15%)".
     *
     * @param  array<string, array{name: string}>  $categories
     */
    public static function label(string $source, Resolution $resolution, array $categories): string
    {
        $category = $resolution->categoryId === null ? '' : ($categories[$resolution->categoryId]['name'] ?? '');
        $percent = $resolution->adjustment?->percentBp;
        $detail = $percent === null ? '' : self::percent($percent);

        return match ($source) {
            Resolution::CUSTOMER_ARTICLE => PriceAgreementText::get('source_customer_article'),
            Resolution::CUSTOMER_CATEGORY => PriceAgreementText::get('source_customer_category', ['detail' => trim("{$category} {$detail}")]),
            Resolution::BUSINESS_PRICE => PriceAgreementText::get('source_business_price'),
            Resolution::GROUP => PriceAgreementText::get('source_group', ['detail' => trim("{$category} {$detail}")]),
            Resolution::PROMO => PriceAgreementText::get('source_promo'),
            Resolution::TIER => PriceAgreementText::get('source_tier'),
            default => PriceAgreementText::get('source_normal'),
        };
    }

    /** Signed basis points as "−15%" or "+10%". */
    private static function percent(int $basisPoints): string
    {
        $text = rtrim(rtrim(number_format(abs($basisPoints) / 100, 2, ',', ''), '0'), ',');

        return ($basisPoints < 0 ? '−' : '+').$text.'%';
    }
}
