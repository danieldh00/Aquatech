<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the old numbers of an article. They stay searchable in the article list.
 */
final class UpdateAliasesController
{
    public function __invoke(UpdateAliasesRequest $request, Article $article, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($request, $article): void {
            $article->aliases()->delete();
            foreach ($request->aliases() as $alias) {
                $article->aliases()->create(['alias' => $alias, 'kind' => 'oud']);
            }
        });
        $audit->record('articles.aliases_updated', $actor->id, ['article' => $article->code, 'count' => count($request->aliases())]);

        return $response->make($article);
    }
}
