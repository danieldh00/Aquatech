<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Audit\AuditLog;
use App\Domains\Stock\PhaseOut;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Archives an article; an article group takes its sub-articles along. A part of an active composed product stays: without
 * it that product could not be made any more (Melding: TAK-0373). The check and the update run under the
 * lock of the compositions, so a composition that is saved meanwhile is seen (Melding: TAK-0455). An article that
 * is already archived stays as it is: a restore brings back the sub-articles with the archive time of their group (Melding: TAK-0459).
 */
final class ArchiveArticleController
{
    public function __invoke(Request $request, Article $article, Compositions $compositions, PhaseOut $phaseOut, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $archived = DB::transaction(static function () use ($article, $compositions, $phaseOut): bool {
            $compositions->lock();
            // Read again: another session can have archived it while this one waited.
            $article->refresh();
            if ($article->archived_at !== null) {
                return false;
            }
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

            // A part of a composed product that is archived now may be done too (Melding: TAK-0589).
            $phaseOut->later();

            return true;
        });
        if ($archived) {
            $audit->record('articles.archived', $actor->id, ['article' => $article->code]);
        }

        return $response->make($article);
    }
}
