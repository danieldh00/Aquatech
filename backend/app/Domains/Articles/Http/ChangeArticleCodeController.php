<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\CodeChange\CodeChange;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Changes the code of an article (admin only); the old code stays searchable as old number.
 */
final class ChangeArticleCodeController
{
    public function __invoke(ChangeArticleCodeRequest $request, Article $article, CodeChange $change, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $change->change($article, $request->newCode(), $actor->id);
        $audit->record('articles.code_changed', $actor->id, ['old' => $result['old'], 'new' => $result['new'], 'documents' => $result['documents']]);

        return $response->make($article->refresh());
    }
}
