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
 * Adds a supplier PDF to an article (at most five; the same file twice is refused).
 */
final class StoreDocumentController
{
    public function __invoke(UploadRequest $request, Article $article, ArticleMedia $media, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $file = $request->uploaded('document');

        $problem = $media->addDocument($article, $file['bytes'], $file['name']);
        if ($problem !== null) {
            throw ValidationException::withMessages(['document' => [ArticleText::get($problem)]]);
        }
        $audit->record('articles.document_added', $actor->id, ['article' => $article->code]);

        return new JsonResponse($media->describe($article), 201);
    }
}
