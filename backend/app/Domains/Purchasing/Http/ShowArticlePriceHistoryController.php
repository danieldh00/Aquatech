<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\ArticleCostHistory;
use App\Domains\Articles\PurchasePrices;
use App\Domains\Purchasing\Ids;
use App\Domains\Purchasing\SupplierPriceChange;
use App\Domains\Purchasing\SupplierPriceHistory;
use App\Domains\Purchasing\SupplierPriceList;
use App\Domains\Suppliers\SupplierDirectory;
use Carbon\CarbonImmutable;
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

        $historyRows = [];
        foreach ($history as $row) {
            $historyRows[] = [
                'id' => $row->id,
                'supplier_name' => $names[$row->supplier_id] ?? '',
                'source' => $row->source,
                'file_name' => $row->price_list_id !== null ? ($files[$row->price_list_id] ?? '') : '',
                'effective_on' => $row->effective_on->toDateString(),
                'gross_price_cents' => $row->gross_price_cents,
                'discount_pct' => $row->discount_pct,
                'cost_price_cents' => $row->cost_price_cents,
                'old_cost_price_cents' => null,
            ];
        }
        // The price of the article itself (TAK-0118): form, receipt, bulk, ...; also for an article without supplier.
        foreach (ArticleCostHistory::query()->select(['id', 'source', 'old_cost_price_cents', 'cost_price_cents', 'created_at'])
            ->where('article_id', $article)->orderByDesc('created_at')->limit(self::LIMIT)->get() as $change) {
            $historyRows[] = [
                'id' => $change->id,
                'supplier_name' => '',
                'source' => $change->source,
                'file_name' => '',
                'effective_on' => CarbonImmutable::parse((string) $change->getRawOriginal('created_at'))->setTimezone(config()->string('app.timezone'))->toDateString(),
                'gross_price_cents' => null,
                'discount_pct' => null,
                'cost_price_cents' => $change->cost_price_cents,
                'old_cost_price_cents' => $change->old_cost_price_cents,
            ];
        }
        usort($historyRows, static fn (array $left, array $right): int => strcmp($right['effective_on'], $left['effective_on']));
        $pendingRows = [];
        foreach ($pending as $row) {
            $pendingRows[] = [
                'id' => $row->id,
                'supplier_name' => $names[$row->supplier_id] ?? '',
                'source' => 'ingepland',
                'file_name' => '',
                'effective_on' => $row->effective_on->toDateString(),
                'gross_price_cents' => $row->gross_price_cents,
                'discount_pct' => $row->discount_pct,
                'cost_price_cents' => $row->cost_price_cents,
                'old_cost_price_cents' => null,
            ];
        }

        return new JsonResponse(['history' => $historyRows, 'pending' => $pendingRows]);
    }
}
