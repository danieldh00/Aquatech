<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Articles\InstallationTimes;
use App\Domains\Klanten\CustomerFinder;
use App\Domains\PriceAgreements\CustomerPrices;
use App\Domains\Webshop\Promo;
use Illuminate\Http\JsonResponse;

/**
 * Search for the quote editor: customers (`customers`) and sellable articles (`articles`), at most 20 each. With
 * `customer_id` an article carries the price of that customer (Prijsafspraken, ADR 0150), otherwise the sale price.
 */
final class QuoteLookupController
{
    private const int LIMIT = 20;

    public function customers(SearchRequest $request, CustomerFinder $finder): JsonResponse
    {
        $data = [];
        foreach ($finder->search($request->search(), self::LIMIT, $request->user()) as $customer) {
            $data[] = [
                'id' => $customer['id'],
                'name' => $customer['company_name'] ?? $customer['name'],
                'company_name' => $customer['company_name'],
                'contact' => $customer['company_name'] !== null ? $customer['name'] : null,
                'email' => $customer['email'],
                'phone' => $customer['phone'],
                'address' => $customer['address'],
                'payment_days' => $customer['payment_days'],
                'language' => $customer['language'],
                'vat_number' => $customer['vat_number'],
                'vat_valid' => $customer['vat_valid'],
                'quote_kind' => $customer['quote_kind'],
            ];
        }

        return new JsonResponse(['data' => $data]);
    }

    public function articles(SearchRequest $request, ArticleDirectory $articles, CustomerPrices $customerPrices, InstallationTimes $times): JsonResponse
    {
        $page = $articles->stockPage($request->search(), null, false, 1, self::LIMIT * 2);
        $ids = array_map(static fn (array $article): string => $article['id'], $page['data']);
        $prices = [];
        foreach ($articles->orderable($ids) as $article) {
            $prices[$article['id']] = $article;
        }
        $customerPrice = $customerPrices->forArticles($request->customerId(), array_values($prices), Promo::today(), $request->withSurcharge());
        $minutes = $times->forArticles($ids);
        $data = [];
        foreach ($ids as $id) {
            if (isset($prices[$id]) && count($data) < self::LIMIT) {
                $article = $prices[$id];
                $data[] = [
                    'id' => $article['id'], 'code' => $article['code'], 'name' => $article['name'], 'unit' => $article['unit'],
                    'unit_price_cents' => $customerPrice[$id] ?? $article['sale_price_cents'], 'vat_rate' => $article['vat_rate'],
                    'minutes_hundredths' => $minutes[$id]['minutes_hundredths'] ?? null,
                ];
            }
        }

        return new JsonResponse(['data' => $data]);
    }
}
