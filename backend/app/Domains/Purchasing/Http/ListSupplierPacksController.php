<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\PurchasePrices;
use App\Domains\Suppliers\Supplier;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/purchasing/suppliers/{supplier}/packs?article_id=: the purchase packs of one article at this supplier, so the
 * purchase order form can offer them when an article is added by hand (Melding: TAK-0030).
 */
final class ListSupplierPacksController
{
    public function __invoke(ListSupplierPacksRequest $request, Supplier $supplier, PurchasePrices $prices): JsonResponse
    {
        $article = Article::query()->select(['id'])->findOrFail($request->string('article_id')->toString());
        $packs = $prices->supplierPacks($supplier->id, [$article->id])[$article->id] ?? [];

        return new JsonResponse(['packs' => array_map(static fn (array $pack): array => [
            'name' => $pack['name'],
            'qty' => $pack['qty'],
            'supplier_sku' => $pack['supplier_sku'],
            'cost_price_cents' => $pack['cost_price_cents'],
        ], $packs)], 200, ['Cache-Control' => 'no-store']);
    }
}
