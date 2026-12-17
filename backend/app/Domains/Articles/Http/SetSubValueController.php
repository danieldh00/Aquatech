<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SubItems\SubItemLinks;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Changes the option value of one sub-article in place (Melding: TAK-0157); the answer is the article group with its
 * sub-articles. The webshop dropdown, the "Variant: <waarde>" line and the article list read the same value.
 */
final class SetSubValueController
{
    public function __invoke(SetSubValueRequest $request, Article $article, SubItemLinks $links, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $before = (array) $article->sub_values;
        $group = DB::transaction(function () use ($article, $request, $links): Article {
            // Re-read the group under a lock, so two edits at once keep each other's values.
            $locked = Article::query()->lockForUpdate()->findOrFail($article->group_id);
            $links->setValue($locked, $article, $request->value());

            return $locked;
        });
        $audit->record('articles.sub_value_changed', $actor->id, ['article' => $article->code, 'group' => $group->code, 'from' => implode(' / ', $before), 'to' => $request->value()]);

        return $response->make($group->refresh());
    }
}
