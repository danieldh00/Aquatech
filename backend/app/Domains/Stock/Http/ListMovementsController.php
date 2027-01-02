<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\Files\StockFiles;
use App\Domains\Stock\MovementDocuments;
use App\Domains\Stock\StockMovement;
use App\Domains\Team\SensitiveData;
use Illuminate\Http\JsonResponse;

/**
 * Artikelen > Mutaties: the stock log, newest first, filtered on article, kind and period, paged. Each movement names the document
 * behind its source; `article` is the one filtered on (Melding: TAK-0543).
 * `files` is the number of files of a receipt, only for whoever may open them (Melding: TAK-0677).
 */
final class ListMovementsController
{
    public function __invoke(ListMovementsRequest $request, ArticleDirectory $articles, MovementDocuments $documents, StockFiles $files): JsonResponse
    {
        $query = StockMovement::query()->select(['id', 'article_id', 'kind', 'quantity', 'balance', 'source', 'note', 'work_order_id', 'user_name', 'created_at']);
        $request->filter($query);
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(perPage: $request->perPage(), page: $request->pageNumber());
        $found = $articles->byIds(array_values(array_map(static fn (StockMovement $movement): string => $movement->article_id, $page->items())));

        $behind = $documents->of(array_values($page->items()));

        $counts = SensitiveData::hides(SensitiveData::PURCHASE, $request->user()) ? [] : $files->counts(array_values($page->items()));

        $data = [];
        foreach ($page->items() as $movement) {
            $view = StockData::movement($movement, $found[$movement->article_id] ?? null, $behind[$movement->id] ?? null);
            $data[] = isset($counts[$movement->id]) ? [...$view, 'files' => $counts[$movement->id]] : $view;
        }

        $chosen = $request->article() === '' ? null : ($articles->byIds([$request->article()])[$request->article()] ?? null);

        return new JsonResponse([
            'data' => $data, 'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(),
            'article' => $chosen === null ? null : ['id' => $chosen['id'], 'code' => $chosen['code'], 'name' => $chosen['name']],
        ]);
    }
}
