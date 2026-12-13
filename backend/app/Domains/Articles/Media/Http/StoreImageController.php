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
 * Sets or replaces the picture of an article. The browser shrinks it first; the server checks the content, strips
 * the metadata and keeps the bytes encrypted.
 */
final class StoreImageController
{
    public function __invoke(UploadRequest $request, Article $article, ArticleMedia $media, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $file = $request->uploaded('image');

        $problem = $media->setImage($article, $file['bytes'], $file['name'], $request->thumbBytes());
        if ($problem !== null) {
            throw ValidationException::withMessages(['image' => [ArticleText::get($problem)]]);
        }
        $audit->record('articles.image_set', $actor->id, ['article' => $article->code]);

        return new JsonResponse($media->describe($article));
    }
}
