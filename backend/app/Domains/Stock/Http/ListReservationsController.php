<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\StockReservation;
use Illuminate\Http\JsonResponse;

/**
 * Artikelen > Gereserveerd: every reservation with the article, newest change first, paged.
 */
final class ListReservationsController
{
    public function __invoke(PageRequest $request, ArticleDirectory $articles): JsonResponse
    {
        $page = StockReservation::query()->select(['id', 'article_id', 'work_order_id', 'web_order_id', 'quantity', 'updated_at'])
            ->orderByDesc('updated_at')->orderBy('id')
            ->paginate(perPage: $request->perPage(), page: $request->pageNumber());
        $found = $articles->byIds(array_values(array_map(static fn (StockReservation $reservation): string => $reservation->article_id, $page->items())));

        $data = [];
        foreach ($page->items() as $reservation) {
            $data[] = ReservationData::of($reservation, $found[$reservation->article_id] ?? null);
        }

        return new JsonResponse(['data' => $data, 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage()]);
    }
}
