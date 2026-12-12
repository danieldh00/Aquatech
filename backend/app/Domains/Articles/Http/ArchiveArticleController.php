<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Archives an article; an article group takes its sub-articles along.
 */
final class ArchiveArticleController
{
    public function __invoke(Request $request, Article $article, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $now = now();

        $article->forceFill(['archived_at' => $now])->save();
        if ($article->is_group) {
            Article::query()->where('group_id', $article->id)->whereNull('archived_at')->update(['archived_at' => $now]);
        }
        $audit->record('articles.archived', $actor->id, ['article' => $article->code]);

        return $response->make($article);
    }
}
