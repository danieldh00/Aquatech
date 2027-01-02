<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\PurchasePrices;
use App\Domains\Suppliers\Supplier;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/purchasing/suppliers/{supplier}/order-quantities?article_ids[]=: "Bestellen per" of these articles at this
 * supplier, so a concept can warn about a quantity that is no full box. Articles that go per piece are left out.
 */
final class ListOrderQuantitiesController
{
    public function __invoke(ListOrderQuantitiesRequest $request, Supplier $supplier, PurchasePrices $prices): JsonResponse
    {
        /** @var list<string> $articleIds */
        $articleIds = $request->validated('article_ids');
        $quantities = [];
        foreach ($prices->supplierLinks($articleIds) as $articleId => $links) {
            foreach ($links as $link) {
                if ($link['supplier_id'] === $supplier->id && $link['order_qty'] > 1) {
                    $quantities[] = ['article_id' => $articleId, 'order_qty' => $link['order_qty']];
                }
            }
        }

        return new JsonResponse(['order_quantities' => $quantities], 200, ['Cache-Control' => 'no-store']);
    }
}
