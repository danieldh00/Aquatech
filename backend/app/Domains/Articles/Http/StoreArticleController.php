<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\PriceFactors;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Adds an article or article group. With price mode `factor` the sale price follows at once.
 */
final class StoreArticleController
{
    public function __invoke(StoreArticleRequest $request, PriceFactors $prices, AuditLog $audit, ArticleResponse $response): JsonResponse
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
        ])->save();

        $audit->record('articles.created', $actor->id, ['article' => $article->code, 'group' => $article->is_group]);
        $prices->reprice($actor->id, 'artikel', [$article->id]);

        return $response->make($article->refresh(), 201);
    }
}
