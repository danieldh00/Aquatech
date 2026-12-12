<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Klanten\CustomerFinder;
use Illuminate\Http\JsonResponse;

/**
 * Search for the quote editor: customers (`customers`) and sellable articles with their sale price (`articles`),
 * at most 20 each.
 */
final class QuoteLookupController
{
    private const int LIMIT = 20;

    public function customers(SearchRequest $request, CustomerFinder $finder): JsonResponse
    {
        $data = [];
        foreach ($finder->search($request->search(), self::LIMIT) as $customer) {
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
            ];
        }

        return new JsonResponse(['data' => $data]);
    }

    public function articles(SearchRequest $request, ArticleDirectory $articles): JsonResponse
    {
        $page = $articles->stockPage($request->search(), null, false, 1, self::LIMIT * 2);
        $ids = array_map(static fn (array $article): string => $article['id'], $page['data']);
        $prices = [];
        foreach ($articles->orderable($ids) as $article) {
            $prices[$article['id']] = $article;
        }
        $data = [];
        foreach ($ids as $id) {
            if (isset($prices[$id]) && count($data) < self::LIMIT) {
                $article = $prices[$id];
                $data[] = [
                    'id' => $article['id'], 'code' => $article['code'], 'name' => $article['name'], 'unit' => $article['unit'],
                    'unit_price_cents' => $article['sale_price_cents'], 'vat_rate' => $article['vat_rate'],
                ];
            }
        }

        return new JsonResponse(['data' => $data]);
    }
}
