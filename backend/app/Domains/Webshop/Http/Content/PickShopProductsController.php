<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Webshop\Content\ContentSanitizer;
use App\Domains\Webshop\Storefront\Models\JsValue;
use App\Domains\Webshop\Storefront\Models\ShopKnowledge;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/content/products: the articles of the webshop for the article picker of the page editor (ADR 0177), by
 * name or code (`q`, every word must match) or the chosen ones (`codes`, in that order). Only what a visitor sees too:
 * the articles come from the catalogue of the shop, with the consumer price.
 */
final class PickShopProductsController
{
    private const int LIMIT = 40;

    public function __invoke(PickShopProductsRequest $request, ShopModelSource $source): JsonResponse
    {
        $catalogue = $source->catalogue();
        $found = $request->has('codes')
            ? self::chosen(ContentSanitizer::codes($request->input('codes'), 20), $catalogue)
            : self::search($request->string('q')->trim()->value(), $catalogue);

        return new JsonResponse(['products' => $found]);
    }

    /**
     * The chosen codes that the shop has. A code of a subartikel keeps its own code, with its artikelgroep's card.
     *
     * @param  list<string>  $codes
     * @param  array<string, mixed>  $catalogue
     * @return list<array{code: string, name: string, image: string, price_cents: int}>
     */
    private static function chosen(array $codes, array $catalogue): array
    {
        $byCode = ShopKnowledge::byCode($catalogue);
        $found = [];
        foreach ($codes as $code) {
            if (isset($byCode[$code])) {
                $found[] = self::row($byCode[$code], $code);
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $catalogue
     * @return list<array{code: string, name: string, image: string, price_cents: int}>
     */
    private static function search(string $query, array $catalogue): array
    {
        $words = JsValue::words(JsValue::lower($query));
        $found = [];
        foreach (ShopKnowledge::listOf($catalogue['products'] ?? null) as $product) {
            $row = self::row($product, JsValue::string($product['code'] ?? null));
            $text = JsValue::lower($row['name'].' '.$row['code']);
            foreach ($words as $word) {
                if (! str_contains($text, $word)) {
                    continue 2;
                }
            }
            $found[] = $row;
            if (count($found) === self::LIMIT) {
                break;
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array{code: string, name: string, image: string, price_cents: int}
     */
    private static function row(array $product, string $code): array
    {
        $price = $product['priceIncl'] ?? null;

        return ['code' => $code, 'name' => JsValue::string($product['name'] ?? null), 'image' => JsValue::text($product['image'] ?? null), 'price_cents' => is_numeric($price) ? (int) round((float) $price * 100) : 0];
    }
}
