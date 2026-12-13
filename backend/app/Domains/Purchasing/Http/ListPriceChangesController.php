<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\PurchasePrices;
use App\Domains\Purchasing\Ids;
use App\Domains\Purchasing\SupplierPriceChange;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The prices from price lists that wait for their effective date (ADR 0127), optionally of one supplier.
 */
final class ListPriceChangesController
{
    public function __invoke(Request $request, PurchasePrices $articles, SupplierDirectory $suppliers): JsonResponse
    {
        $query = SupplierPriceChange::query()
            ->select(['id', 'supplier_id', 'article_id', 'effective_on', 'supplier_sku', 'gross_price_cents', 'discount_pct', 'cost_price_cents'])
            ->orderBy('effective_on')->orderBy('id')->limit(5000);
        $supplierId = $request->query('supplier_id');
        if (is_string($supplierId) && preg_match('/^[0-9a-f-]{36}$/i', $supplierId) === 1) {
            $query->where('supplier_id', $supplierId);
        }
        $changes = $query->get();
        $facts = $articles->articles(Ids::list($changes->pluck('article_id')));
        $names = $suppliers->names(Ids::list($changes->pluck('supplier_id')));
        $list = [];
        foreach ($changes as $change) {
            $list[] = [
                'id' => $change->id,
                'supplier_id' => $change->supplier_id,
                'supplier_name' => $names[$change->supplier_id] ?? '',
                'article_id' => $change->article_id,
                'code' => $facts[$change->article_id]['code'] ?? '',
                'name' => $facts[$change->article_id]['name'] ?? '',
                'effective_on' => $change->effective_on->toDateString(),
                'gross_price_cents' => $change->gross_price_cents,
                'discount_pct' => $change->discount_pct,
                'cost_price_cents' => $change->cost_price_cents,
                'current_cost_price_cents' => $facts[$change->article_id]['cost_price_cents'] ?? null,
            ];
        }

        return new JsonResponse(['changes' => $list]);
    }
}
