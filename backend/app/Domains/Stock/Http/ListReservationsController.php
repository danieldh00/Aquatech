<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\ComponentDemand;
use App\Domains\Stock\StockReservation;
use Illuminate\Http\JsonResponse;

/**
 * Artikelen > Gereserveerd: every reservation with the article, newest change first, paged. The parts held for composed
 * products that still have to be made (Melding: TAK-0373) come first: they are what has to be made or bought.
 */
final class ListReservationsController
{
    public function __invoke(PageRequest $request, ArticleDirectory $articles, ComponentDemand $demand): JsonResponse
    {
        $held = $demand->ofPart(null);
        $offset = ($request->pageNumber() - 1) * $request->perPage();
        $parts = array_slice($held, $offset, $request->perPage());
        $query = StockReservation::query()->select(['id', 'article_id', 'work_order_id', 'web_order_id', 'quantity', 'updated_at']);
        $total = $query->count() + count($held);
        $reservations = $query->orderByDesc('updated_at')->orderBy('id')
            ->offset(max(0, $offset - count($held)))->limit($request->perPage() - count($parts))->get()->all();
        $found = $articles->byIds(array_values(array_unique([
            ...array_column($parts, 'article_id'), ...array_column($parts, 'composed_id'),
            ...array_map(static fn (StockReservation $reservation): string => $reservation->article_id, $reservations),
        ])));

        $data = [];
        foreach ($parts as $part) {
            $data[] = ReservationData::ofPart($part, $found[$part['composed_id']]['code'] ?? '', $found[$part['article_id']] ?? null);
        }
        foreach ($reservations as $reservation) {
            $data[] = ReservationData::of($reservation, $found[$reservation->article_id] ?? null);
        }

        return new JsonResponse(['data' => $data, 'total' => $total, 'page' => $request->pageNumber(), 'per_page' => $request->perPage()]);
    }
}
