<?php

namespace App\Domains\PriceAgreements;

use App\Domains\Klanten\Customer;

/**
 * The price a customer pays per article outside the shop cart (ADR 0150), for the quote editor and the MCP tool
 * prijs_voor_klant: a business customer gets its Prijsafspraken on the gross price, everyone else the sale price.
 * Only the final price comes out: a surcharge is never visible as such. An archived customer gets the sale price,
 * as in the shop. Promo, staffel and packaging prices are not applied here: a quote line has its own price.
 */
final class CustomerPrices
{
    public function __construct(private readonly PriceAgreementDirectory $directory) {}

    /**
     * Price excluding VAT per article id.
     *
     * @param  list<array{id: string, sale_price_cents: int, business_price_cents: int|null, category_id: string|null, no_customer_discount: bool}>  $articles
     * @param  bool  $withSurcharge  false for a Handel quote: the installation surcharge does not count there
     * @return array<string, int>
     */
    public function forArticles(?string $customerId, array $articles, string $today, bool $withSurcharge = true): array
    {
        $customer = $customerId === null ? null : Customer::query()->select(['id', 'customer_group', 'price_group_id'])
            ->whereKey($customerId)->whereNull('anonymized_at')->whereNull('archived_at')->first();
        $rules = $customer !== null && $customer->customer_group === Customer::BUSINESS
            ? $this->directory->rulesFor($customer->id, $customer->price_group_id, $today)
            : null;

        $prices = [];
        foreach ($articles as $article) {
            $gross = $article['sale_price_cents'];
            $prices[$article['id']] = $rules === null ? $gross
                : $rules->resolve($article['id'], $article['category_id'], $article['no_customer_discount'], $article['business_price_cents'], $withSurcharge)->settle($gross)['price_cents'];
        }

        return $prices;
    }
}
