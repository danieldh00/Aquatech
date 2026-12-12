<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\PriceFactors;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the suppliers of an article. Another preferred supplier can change the price factor, so the sale price
 * follows at once.
 */
final class UpdateArticleSuppliersController
{
    public function __invoke(UpdateArticleSuppliersRequest $request, Article $article, PriceFactors $prices, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        // Links and the sale price that follows the preferred supplier change together, or not at all.
        DB::transaction(function () use ($request, $article, $prices, $actor): void {
            $article->supplierLinks()->delete();
            foreach ($request->links() as $link) {
                $packs = $link['packs'];
                unset($link['packs']);
                $saved = $article->supplierLinks()->create($link);
                foreach ($packs as $position => $pack) {
                    $saved->packs()->create([...$pack, 'sort' => $position]);
                }
            }
            $prices->reprice($actor->id, 'voorkeursleverancier', [$article->id]);
        });
        $audit->record('articles.suppliers_updated', $actor->id, ['article' => $article->code, 'count' => count($request->links())]);

        return $response->make($article->refresh());
    }
}
