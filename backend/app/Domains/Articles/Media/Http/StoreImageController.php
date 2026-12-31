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
 * Adds a picture to an article; the ones that are there stay (Melding: TAK-0634). The browser shrinks it first; the server checks the content, strips
 * the metadata and keeps the bytes encrypted.
 */
final class StoreImageController
{
    public function __invoke(UploadRequest $request, Article $article, ArticleMedia $media, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $file = $request->uploaded('image');

        $problem = $media->addImage($article, $file['bytes'], $file['name'], $request->sizedBytes());
        if ($problem !== null) {
            throw ValidationException::withMessages(['image' => [ArticleText::get($problem)]]);
        }
        $audit->record('articles.image_added', $actor->id, ['article' => $article->code]);

        return new JsonResponse($media->describe($article));
    }
}
