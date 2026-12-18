<?php

namespace App\Domains\Webshop\ShippingClasses\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\ShippingClasses\CartShipping;
use App\Domains\Webshop\ShopPricer;
use Illuminate\Http\JsonResponse;

/**
 * The shipping-class cost for the lines of a quote or a manual order (Melding: TAK-0080, ADR 0152). Nothing is
 * saved: the editor puts the amount on its shipping line, which stays editable. The articles are looked up by code
 * among all orderable articles of the organisation (also those not published in the shop); codes without an article
 * (free text lines, labour) count for nothing. An unknown customer is 404, never silently a private customer; the
 * classes apply whether or not the webshop module is on (they are the organisation's shipping rates).
 */
final class CalculateShippingController
{
    public function __invoke(CalculateShippingRequest $request, ArticleDirectory $articles, CustomerDirectory $customers, CartShipping $classShipping): JsonResponse
    {
        $buyer = Buyer::guest();
        $customerId = $request->customerId();
        if ($customerId !== null) {
            $profile = $customers->pricingProfile($customerId);
            if ($profile === null) {
                return new JsonResponse(['message' => __('webshop.customer_not_found'), 'code' => 'customer_not_found'], 404);
            }
            $buyer = Buyer::fromProfile($profile);
        }

        $destination = $request->destination();

        return new JsonResponse(['shipping_class' => $classShipping->quote($this->linesOf($request->lines(), $articles), CartShipping::typeOf($buyer), $request->subtotalExclCents(), $destination['country'], $destination['postcode'])]);
    }

    /**
     * The lines with a known article, with the packaging when the code is CODE@PACK.
     *
     * @param  list<array{code: string, qty: int}>  $wanted
     * @return list<array{article_id: string, name: string, qty: int, packaging: array{code: string, factor: int}|null}>
     */
    private function linesOf(array $wanted, ArticleDirectory $articles): array
    {
        $split = [];
        foreach ($wanted as $line) {
            [$base, $pack] = ShopPricer::split(mb_strtoupper($line['code']));
            $split[] = ['base' => $base, 'pack' => $pack, 'qty' => $line['qty']];
        }
        $byCode = [];
        foreach ($articles->orderable(codes: array_values(array_unique(array_column($split, 'base')))) as $article) {
            $byCode[mb_strtoupper($article['code'])] = $article;
        }
        $packagingOf = [];
        foreach ($articles->packagings(array_values(array_map(static fn (array $article): string => $article['id'], $byCode))) as $packaging) {
            $packagingOf[$packaging['article_id'].'|'.mb_strtoupper($packaging['code'])] = $packaging;
        }
        $lines = [];
        foreach ($split as $line) {
            $article = $byCode[$line['base']] ?? null;
            if ($article === null) {
                continue;
            }
            $packaging = $line['pack'] === '' ? null : ($packagingOf[$article['id'].'|'.$line['pack']] ?? null);
            $lines[] = [
                'article_id' => $article['id'],
                'name' => $article['name'],
                'qty' => $line['qty'],
                'packaging' => $packaging === null ? null : ['code' => $packaging['code'], 'factor' => $packaging['factor']],
            ];
        }

        return $lines;
    }
}
