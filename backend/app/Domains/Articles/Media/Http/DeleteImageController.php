<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Removes one picture of an article. When it was the main picture, the next one takes its place.
 */
final class DeleteImageController
{
    public function __invoke(Request $request, Article $article, string $image, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (ArticleImage::query()->where('article_id', $article->id)->whereKey($image)->delete() === 0) {
            abort(404);
        }
        $audit->record('articles.image_removed', $actor->id, ['article' => $article->code]);

        return new Response(status: 204);
    }
}
