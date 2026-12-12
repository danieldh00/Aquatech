<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\StockMovement;
use Illuminate\Http\JsonResponse;

/**
 * Artikelen > Mutaties: the stock log, newest first, filtered on article, kind and period, paged.
 */
final class ListMovementsController
{
    public function __invoke(ListMovementsRequest $request, ArticleDirectory $articles): JsonResponse
    {
        $query = StockMovement::query()->select(['id', 'article_id', 'kind', 'quantity', 'balance', 'source', 'note', 'user_name', 'created_at']);
        if ($request->article() !== '') {
            $query->where('article_id', $request->article());
        }
        if ($request->kind() !== '') {
            $query->where('kind', $request->kind());
        }
        $from = $request->from();
        if ($from !== null) {
            $query->where('created_at', '>=', $from);
        }
        $until = $request->until();
        if ($until !== null) {
            $query->where('created_at', '<', $until);
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(perPage: $request->perPage(), page: $request->pageNumber());
        $found = $articles->byIds(array_values(array_map(static fn (StockMovement $movement): string => $movement->article_id, $page->items())));

        $data = [];
        foreach ($page->items() as $movement) {
            $data[] = StockData::movement($movement, $found[$movement->article_id] ?? null);
        }

        return new JsonResponse(['data' => $data, 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage()]);
    }
}
