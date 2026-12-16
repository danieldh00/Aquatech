<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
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
            // Only the difference is written, so the date and user of an old code made by a code change stay.
            $wanted = array_map(static fn (string $alias): string => mb_strtolower($alias), $request->aliases());
            $article->aliases()->get()->each(static function (ArticleAlias $existing) use ($wanted): void {
                if (! in_array(mb_strtolower($existing->alias), $wanted, true)) {
                    $existing->delete();
                }
            });
            $kept = $article->aliases()->pluck('alias')->map(static fn (mixed $alias): string => is_string($alias) ? mb_strtolower($alias) : '')->all();
            foreach ($request->aliases() as $alias) {
                if (! in_array(mb_strtolower($alias), $kept, true)) {
                    $article->aliases()->create(['alias' => $alias, 'kind' => 'oud']);
                }
            }
        });
        $audit->record('articles.aliases_updated', $actor->id, ['article' => $article->code, 'count' => count($request->aliases())]);

        return $response->make($article);
    }
}
