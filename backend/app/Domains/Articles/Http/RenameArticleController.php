<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Changes only the name of one article (Melding: TAK-0325), for the inline edit in the Subartikelen card. Code, option
 * value, price, order and status stay. The answer is the article group when the article is a sub-article (the card
 * shows its sub-articles), else the article itself.
 */
final class RenameArticleController
{
    public function __invoke(RenameArticleRequest $request, Article $article, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $before = $article->name;
        $article->forceFill(['name' => $request->name()])->save();
        $audit->record('articles.renamed', $actor->id, ['article' => $article->code, 'from' => $before, 'to' => $article->name]);

        $target = $article->group_id === null ? $article : Article::query()->findOrFail($article->group_id);

        return $response->make($target->refresh());
    }
}
