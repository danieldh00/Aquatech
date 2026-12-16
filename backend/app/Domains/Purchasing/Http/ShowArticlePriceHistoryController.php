<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\PurchasePrices;
use App\Domains\Purchasing\Ids;
use App\Domains\Purchasing\SupplierPriceChange;
use App\Domains\Purchasing\SupplierPriceHistory;
use App\Domains\Purchasing\SupplierPriceList;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Http\JsonResponse;

/**
 * The purchase prices of an article over time (TAK-0065): what took effect (newest first, from price lists and typed
 * prices) and what waits for its effective date.
 */
final class ShowArticlePriceHistoryController
{
    private const int LIMIT = 200;

    public function __invoke(string $article, PurchasePrices $articles, SupplierDirectory $suppliers): JsonResponse
    {
        abort_if(($articles->articles([$article])[$article] ?? null) === null, 404);
        $history = SupplierPriceHistory::query()
            ->select(['id', 'supplier_id', 'price_list_id', 'source', 'effective_on', 'gross_price_cents', 'discount_pct', 'cost_price_cents'])
            ->where('article_id', $article)->orderByDesc('effective_on')->orderByDesc('created_at')->limit(self::LIMIT)->get();
        $pending = SupplierPriceChange::query()
            ->select(['id', 'supplier_id', 'effective_on', 'gross_price_cents', 'discount_pct', 'cost_price_cents'])
            ->where('article_id', $article)->orderBy('effective_on')->get();
        $names = $suppliers->names(Ids::list([...$history->pluck('supplier_id'), ...$pending->pluck('supplier_id')]));
        $files = SupplierPriceList::query()->whereIn('id', Ids::list($history->pluck('price_list_id')))->pluck('file_name', 'id');

        $rows = static fn ($items, bool $applied): array => $items->map(static fn ($row): array => [
            'id' => $row->id,
            'supplier_name' => $names[$row->supplier_id] ?? '',
            'source' => $applied ? $row->source : 'ingepland',
            'file_name' => $applied && $row->price_list_id !== null ? ($files[$row->price_list_id] ?? '') : '',
            'effective_on' => $row->effective_on->toDateString(),
            'gross_price_cents' => $row->gross_price_cents,
            'discount_pct' => $row->discount_pct,
            'cost_price_cents' => $row->cost_price_cents,
        ])->all();

        return new JsonResponse(['history' => $rows($history, true), 'pending' => $rows($pending, false)]);
    }
}
