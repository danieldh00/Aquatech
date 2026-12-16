<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockReservation;
use Illuminate\Http\JsonResponse;

/**
 * The stock of one article: stock line, open FIFO layers, the last movements and the reservations.
 */
final class ShowStockArticleController
{
    private const int MOVEMENTS = 25;

    public function __invoke(string $article, ArticleDirectory $articles, StockLedger $ledger, CostLayers $layers): JsonResponse
    {
        $found = StockArticle::findOrFail($articles, $article);
        $level = StockLevel::query()->select(['article_id', 'on_hand', 'min_qty', 'reorder_qty', 'location'])->where('article_id', $found['id'])->first();
        $reserved = $ledger->reserved([$found['id']])[$found['id']] ?? 0;
        $value = $layers->valueByArticle([$found['id']])[$found['id']] ?? null;

        $openLayers = [];
        foreach (StockLayer::query()->select(['id', 'received_at', 'quantity', 'remaining', 'unit_cost_cents', 'source', 'freight_cents', 'freight_source'])
            ->where('article_id', $found['id'])->where('remaining', '>', 0)->orderBy('received_at')->orderBy('created_at')->get() as $layer) {
            $openLayers[] = [
                'id' => $layer->id,
                'received_at' => $layer->received_at->toIso8601String(),
                'quantity' => Quantity::format(Quantity::parse($layer->quantity)),
                'remaining' => Quantity::format(Quantity::parse($layer->remaining)),
                'unit_cost_cents' => $layer->unit_cost_cents,
                'source' => $layer->source,
                'freight_cents' => $layer->freight_cents,
                'freight_source' => $layer->freight_source,
            ];
        }
        $movements = [];
        foreach (StockMovement::query()->select(['id', 'article_id', 'kind', 'quantity', 'balance', 'source', 'note', 'user_name', 'created_at'])
            ->where('article_id', $found['id'])->orderByDesc('created_at')->orderByDesc('id')->limit(self::MOVEMENTS)->get() as $movement) {
            $movements[] = StockData::movement($movement);
        }
        $reservations = [];
        foreach (StockReservation::query()->select(['id', 'article_id', 'work_order_id', 'web_order_id', 'quantity', 'updated_at'])->where('article_id', $found['id'])->orderBy('created_at')->get() as $reservation) {
            $reservations[] = ReservationData::of($reservation);
        }

        return new JsonResponse([
            ...StockData::line($found, $level, $reserved, $value),
            'layers' => $openLayers,
            'movements' => $movements,
            'reservations' => $reservations,
        ]);
    }
}
