<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Removes the picture of an article.
 */
final class DeleteImageController
{
    public function __invoke(Request $request, Article $article, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (ArticleImage::query()->where('article_id', $article->id)->delete() === 0) {
            abort(404);
        }
        $audit->record('articles.image_removed', $actor->id, ['article' => $article->code]);

        return new Response(status: 204);
    }
}
