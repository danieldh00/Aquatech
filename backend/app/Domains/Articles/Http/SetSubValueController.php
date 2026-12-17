<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\SubItems\SubItemLinks;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
            // The sub-article too: a second edit must start from the value the first one saved.
            $article = Article::query()->findOrFail($article->id);
            // The request checked this too, but before the lock: two edits at once must not both win.
            $attribute = (string) (array_key_first((array) $article->sub_values) ?? SubItemLinks::attributeOf($locked));
            if ($links->valueTaken($locked, $attribute, $request->value(), $article->id)) {
                throw ValidationException::withMessages(['value' => ArticleText::get('sub_values_taken')]);
            }
            $links->setValue($locked, $article, $request->value());

            return $locked;
        });
        $audit->record('articles.sub_value_changed', $actor->id, ['article' => $article->code, 'group' => $group->code, 'from' => implode(' / ', $before), 'to' => $request->value()]);

        return $response->make($group->refresh());
    }
}
