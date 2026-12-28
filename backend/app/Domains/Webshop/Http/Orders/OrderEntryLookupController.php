<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Klanten\AddressParser;
use App\Domains\Klanten\CustomerFinder;
use App\Domains\Webshop\ShopPricer;
use Illuminate\Http\JsonResponse;

/**
 * The searches of Nieuwe bestelling (TAK-0040): customers with their delivery address and payment term, and the
 * articles that can be ordered (published in the shop, as the price preview needs), at most 20 each.
 *
 * @phpstan-import-type FoundCustomer from CustomerFinder
 */
final class OrderEntryLookupController
{
    private const int LIMIT = 20;

    public function customers(EntrySearchRequest $request, CustomerFinder $finder): JsonResponse
    {
        $data = [];
        foreach ($finder->search($request->search(), self::LIMIT, $request->user()) as $customer) {
            $data[] = self::customer($customer);
        }

        return new JsonResponse(['data' => $data]);
    }

    /**
     * A customer as the form of Nieuwe bestelling takes it.
     *
     * @param  FoundCustomer  $customer
     * @return array<string, mixed>
     */
    public static function customer(array $customer): array
    {
        $company = $customer['company_name'];

        return [
            'id' => $customer['id'],
            'name' => $company ?? $customer['name'],
            'contact' => $company !== null ? $customer['name'] : null,
            'email' => $customer['email'],
            'phone' => $customer['phone'],
            'payment_days' => $customer['payment_days'],
            'address' => AddressParser::parse((string) $customer['address'], $customer['name'], $company),
            'vat_number' => $customer['vat_number'],
            'vat_valid' => $customer['vat_valid'],
        ];
    }

    public function articles(EntrySearchRequest $request, ArticleDirectory $articles, ShopPricer $pricer): JsonResponse
    {
        $page = $articles->stockPage($request->search(), null, false, 1, self::LIMIT * 2);
        $ids = array_map(static fn (array $article): string => $article['id'], $page['data']);
        // Only what the price preview can price: an orderable article that is published in the shop (an artikelgroep is not).
        $rows = $pricer->published($articles->orderable($ids));
        $found = [];
        foreach ($rows as $row) {
            $found[$row['article']['id']] = $row['article'];
        }
        $packagings = [];
        foreach ($articles->packagings(array_keys($found)) as $packaging) {
            $packagings[$packaging['article_id']][] = ['code' => $found[$packaging['article_id']]['code'].'@'.$packaging['code'], 'name' => $packaging['name'], 'factor' => $packaging['factor']];
        }
        $data = [];
        foreach ($ids as $id) {
            if (isset($found[$id]) && count($data) < self::LIMIT) {
                $data[] = ['id' => $id, 'code' => $found[$id]['code'], 'name' => $found[$id]['name'], 'unit' => $found[$id]['unit'], 'packagings' => $packagings[$id] ?? []];
            }
        }

        return new JsonResponse(['data' => $data]);
    }
}
