<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Takes an article out of the archive; an article group takes the sub-articles along that were archived with it.
 */
final class RestoreArticleController
{
    public function __invoke(Request $request, Article $article, Compositions $compositions, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $ids = [$article->id];
        if ($article->is_group && $article->archived_at !== null) {
            foreach (Article::query()->where('group_id', $article->id)->where('archived_at', $article->archived_at)->get(['id']) as $sub) {
                $ids[] = $sub->id;
            }
        }
        $problem = array_first($article->archived_at === null ? [] : $compositions->restoreProblems($ids));
        if ($problem !== null) {
            throw ValidationException::withMessages(['article' => [$problem]]);
        }
        Article::query()->whereIn('id', $ids)->whereKeyNot($article->id)->update(['archived_at' => null]);
        $article->forceFill(['archived_at' => null])->save();
        $audit->record('articles.restored', $actor->id, ['article' => $article->code]);

        return $response->make($article);
    }
}
