<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\ArticleSupplier;
use App\Domains\Suppliers\Supplier;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/purchasing/suppliers/{supplier}/order-quantities?article_ids[]=: "Bestellen per" of these articles at this
 * supplier, so a concept can warn about a quantity that is no full box. Articles that go per piece are left out.
 */
final class ListOrderQuantitiesController
{
    public function __invoke(ListOrderQuantitiesRequest $request, Supplier $supplier): JsonResponse
    {
        $links = ArticleSupplier::query()->select(['article_id', 'order_qty'])
            ->where('supplier_id', $supplier->id)->whereIn('article_id', $request->array('article_ids'))->where('order_qty', '>', 1)->get();

        return new JsonResponse(['order_quantities' => $links->map(static fn (ArticleSupplier $link): array => [
            'article_id' => $link->article_id,
            'order_qty' => $link->order_qty,
        ])->values()->all()], 200, ['Cache-Control' => 'no-store']);
    }
}
