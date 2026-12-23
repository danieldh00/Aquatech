<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Archives an article; an article group takes its sub-articles along. A part of an active composed product stays: without
 * it that product could not be made any more (Melding: TAK-0373). The check and the update run under the
 * lock of the compositions, so a composition that is saved meanwhile is seen (Melding: TAK-0455).
 */
final class ArchiveArticleController
{
    public function __invoke(Request $request, Article $article, Compositions $compositions, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        DB::transaction(static function () use ($article, $compositions): void {
            $compositions->lock();
            $now = now();
            $ids = [$article->id];
            if ($article->is_group) {
                foreach (Article::query()->where('group_id', $article->id)->whereNull('archived_at')->get(['id']) as $sub) {
                    $ids[] = $sub->id;
                }
            }
            $usedIn = array_values(array_unique(array_merge(...array_values($compositions->usedIn($ids)))));
            if ($usedIn !== []) {
                throw ValidationException::withMessages(['article' => [ArticleText::get('composition_in_use', ['codes' => implode(', ', $usedIn)])]]);
            }

            $article->forceFill(['archived_at' => $now])->save();
            if ($article->is_group) {
                Article::query()->where('group_id', $article->id)->whereNull('archived_at')->update(['archived_at' => $now]);
            }
        });
        $audit->record('articles.archived', $actor->id, ['article' => $article->code]);

        return $response->make($article);
    }
}
