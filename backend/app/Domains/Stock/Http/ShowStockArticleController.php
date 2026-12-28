<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\ComponentDemand;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\ReservationOwners;
use App\Domains\Stock\ShelfGoods;
use App\Domains\Stock\StockDirectory;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockReservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The stock of one article: stock line, open FIFO layers, the last movements, the reservations and what is off the shelf but
 * not booked off yet. A composed product
 * (Melding: TAK-0373) also has `assembly`: how many pieces can still be made, the part that runs out first and the total.
 */
final class ShowStockArticleController
{
    private const int MOVEMENTS = 25;

    public function __invoke(Request $request, string $article, ArticleDirectory $articles, StockLedger $ledger, CostLayers $layers, StockDirectory $stock, ComponentDemand $demand, ShelfGoods $shelfGoods, ReservationOwners $owners): JsonResponse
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
        $holding = $demand->ofPart($found['id']);
        $composed = $articles->byIds(array_values(array_unique(array_column($holding, 'composed_id'))));
        $own = StockReservation::query()->select(['id', 'article_id', 'work_order_id', 'web_order_id', 'quantity', 'updated_at'])->where('article_id', $found['id'])->orderBy('created_at')->get();
        $holders = $owners->of([...array_column($holding, 'work_order_id'), ...$own->map(static fn (StockReservation $reservation): ?string => $reservation->work_order_id)->all()],
            [...array_column($holding, 'web_order_id'), ...$own->map(static fn (StockReservation $reservation): ?string => $reservation->web_order_id)->all()], $request->user());
        $reservations = [];
        foreach ($own as $reservation) {
            $reservations[] = ReservationData::of($reservation, null, $holders[$reservation->work_order_id ?? (string) $reservation->web_order_id] ?? null);
        }
        foreach ($holding as $held) {
            $reservations[] = ReservationData::ofPart($held, $composed[$held['composed_id']]['code'] ?? '', null, $holders[$held['work_order_id'] ?? (string) $held['web_order_id']] ?? null);
        }
        $assembly = $stock->assembly($found['id']);

        return new JsonResponse([
            ...StockData::line($found, $level, $reserved, $value),
            'layers' => $openLayers,
            'movements' => $movements,
            'reservations' => $reservations,
            'off_shelf' => array_map(static fn (array $goods): array => [...$goods, 'quantity' => Quantity::format($goods['quantity'])], $shelfGoods->now([$found['id']])[$found['id']] ?? []),
            'assembly' => $assembly === null ? null : [
                'makeable' => $assembly['makeable'], 'total' => $assembly['total'],
                'limited_by' => $assembly['limited_by'] === null ? null : $articles->codeOf($assembly['limited_by']),
            ],
        ]);
    }
}
