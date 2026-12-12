<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Takes an article out of the archive; an article group takes the sub-articles along that were archived with it.
 */
final class RestoreArticleController
{
    public function __invoke(Request $request, Article $article, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($article->is_group && $article->archived_at !== null) {
            Article::query()->where('group_id', $article->id)->where('archived_at', $article->archived_at)->update(['archived_at' => null]);
        }
        $article->forceFill(['archived_at' => null])->save();
        $audit->record('articles.restored', $actor->id, ['article' => $article->code]);

        return $response->make($article);
    }
}
