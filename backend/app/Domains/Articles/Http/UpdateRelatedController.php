<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the "Past bij" list of an article.
 */
final class UpdateRelatedController
{
    public function __invoke(UpdateRelatedRequest $request, Article $article, AuditLog $audit, RelatedResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $ids = $request->ids();

        DB::transaction(function () use ($article, $ids): void {
            Article::query()->whereKey($article->id)->lockForUpdate()->first();
            $article->related()->delete();
            foreach ($ids as $position => $id) {
                $article->related()->create(['related_id' => $id, 'sort' => $position]);
            }
        });
        $audit->record('articles.related_updated', $actor->id, ['article' => $article->code, 'count' => count($ids)]);

        return $response->make($article);
    }
}
