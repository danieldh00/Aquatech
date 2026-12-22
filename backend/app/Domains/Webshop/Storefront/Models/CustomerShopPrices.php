<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\Storefront\Forms\ShopVisitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The business prices a signed-in business customer sees in the shop (Melding: TAK-0332): the prices of its own
 * Prijsafspraken, computed by ShopPricer exactly as the cart computes them, instead of the catalogue prices that are the
 * same for every business customer. Guests and private customers keep the catalogue as it is.
 *
 * @phpstan-type Prices array<string, array{business: array{excl_cents: int, incl_cents: int, list_excl_cents: int, category_discount_bp: int}, packagings: array<string, array{excl_cents: int, incl_cents: int}>}>
 */
final class CustomerShopPrices
{
    /** How long (seconds) the prices of one customer stay fresh: as long as the shared catalogue (ShopModelSource). */
    private const int CACHE_SECONDS = 30;

    /** The request attribute that keeps the prices for the rest of the request. */
    private const string ATTRIBUTE = 'shop.customer_prices';

    public function __construct(
        private readonly ShopVisitor $visitor,
        private readonly ShopPricer $pricer,
    ) {}

    /**
     * The prices of the visitor, once per request: empty for a guest, a private customer or staff.
     *
     * @param  Request  $request  The visitor's request.
     * @return Prices
     */
    public function of(Request $request): array
    {
        $known = $request->attributes->get(self::ATTRIBUTE);
        if (is_array($known)) {
            /** @var Prices $known */
            return $known;
        }
        $user = $this->visitor->user($request);
        $customer = $user === null ? null : $this->visitor->customer($user);
        $prices = [];
        if ($customer !== null && $customer['buyer']->hasAgreements()) {
            $buyer = $customer['buyer'];
            $today = ShopModelSource::today();
            /** @var Prices $prices */
            $prices = Cache::store('file')->remember(
                'shop:klantprijzen:'.$customer['id'].':'.$today,
                self::CACHE_SECONDS,
                fn (): array => $this->pricer->customerCatalogue($buyer, $today),
            );
        }
        $request->attributes->set(self::ATTRIBUTE, $prices);

        return $prices;
    }

    /**
     * The catalogue with these prices on its products, sub-articles and choices.
     *
     * @param  array<string, mixed>  $catalogue  The catalogue (ShopModelSource::catalogue).
     * @param  Prices  $prices  The prices of the customer.
     * @return array<string, mixed>
     */
    public static function onCatalogue(array $catalogue, array $prices): array
    {
        if ($prices === []) {
            return $catalogue;
        }

        /** @var array{products: list<array<string, mixed>>, subItemProducts: list<array<string, mixed>>, categories: list<array<string, mixed>>, groups: list<array<string, mixed>>, featured: list<array<string, mixed>>, bestsellers: list<array<string, mixed>>, discountByCode: array<string, float|int>} $catalogue */
        return ShopCatalogue::withBusinessPrices($catalogue, array_map(static fn (array $entry): array => $entry['business'], $prices));
    }

    /**
     * The articles of the list-page feed with these prices: the article's business price and that of each packaging
     * (null for a packaging the customer may not buy, as in the feed).
     *
     * @param  array<string, array<string, mixed>>  $articles  The feed's articles by code (ShopModelSource::listFeed).
     * @param  Prices  $prices  The prices of the customer.
     * @return array<string, array<string, mixed>>
     */
    public static function onArticles(array $articles, array $prices): array
    {
        foreach ($prices as $code => $entry) {
            if (! isset($articles[$code])) {
                continue;
            }
            $articles[$code]['business'] = [...(is_array($articles[$code]['business'] ?? null) ? $articles[$code]['business'] : []), ...$entry['business']];
            $packagings = [];
            foreach (is_array($articles[$code]['packagings'] ?? null) ? $articles[$code]['packagings'] : [] as $packaging) {
                if (is_array($packaging)) {
                    $packCode = is_string($packaging['code'] ?? null) ? $packaging['code'] : '';
                    $packaging['business'] = $entry['packagings'][$packCode] ?? null;
                }
                $packagings[] = $packaging;
            }
            $articles[$code]['packagings'] = $packagings;
        }

        return $articles;
    }
}
