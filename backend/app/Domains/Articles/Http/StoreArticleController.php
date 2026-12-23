<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCostHistory;
use App\Domains\Articles\Composition\CompositionInput;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Articles\PriceFactors;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Adds an article or article group. With price mode `factor` the sale price follows at once.
 */
final class StoreArticleController
{
    public function __invoke(StoreArticleRequest $request, PriceFactors $prices, Compositions $compositions, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $kind = $request->kind();

        $article = new Article;
        $article->fill(ArticleFields::values($request, $request->isGroup()));
        $article->forceFill([
            'code' => $request->code(),
            'is_group' => $request->isGroup(),
            'sub_group_id' => $kind?->id,
            'main_group_id' => $kind?->main_group_id,
            'sub_values' => [],
        ]);
        // The article and its factor price are saved together.
        DB::transaction(function () use ($request, $article, $prices, $compositions, $actor): void {
            $article->save();
            if (! $article->is_group && ArticleFields::mayPrice($request)) {
                $compositions->save($article, CompositionInput::parts($request) ?? []);
            }
            if (! $article->is_group) {
                ArticleCostHistory::note($article->id, null, $article->cost_price_cents, 'artikel', $actor->id);
            }
            $prices->reprice($actor->id, 'artikel', [$article->id], direct: true);
        });

        $audit->record('articles.created', $actor->id, ['article' => $article->code, 'group' => $article->is_group]);

        return $response->make($article->refresh(), 201);
    }
}
