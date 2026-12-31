<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Chooses the main picture of an article, or the order of its pictures (Melding: TAK-0634): the pictures named come
 * first, the others follow as they were.
 */
final class OrderImagesController
{
    public function __invoke(OrderImagesRequest $request, Article $article, ArticleMedia $media, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $media->orderImages($article, $request->ids())) {
            throw ValidationException::withMessages(['ids' => [ArticleText::get('images_changed')]]);
        }
        $audit->record('articles.images_ordered', $actor->id, ['article' => $article->code]);

        return new JsonResponse($media->describe($article));
    }
}
