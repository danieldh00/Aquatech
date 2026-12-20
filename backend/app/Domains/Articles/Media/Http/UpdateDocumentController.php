<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Chooses whether a PDF may be offered for download in the shop; a PDF that goes public is rebuilt first
 * (ArticleMedia::setPublic, Melding: TAK-0311).
 */
final class UpdateDocumentController
{
    public function __invoke(UpdateDocumentRequest $request, Article $article, string $document, ArticleMedia $media, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = $media->document($article, $document) ?? abort(404);

        $problem = $media->setPublic($found, $request->boolean('public'));
        if ($problem !== null) {
            throw ValidationException::withMessages(['public' => $problem]);
        }
        $audit->record('articles.document_changed', $actor->id, ['article' => $article->code, 'public' => $request->boolean('public')]);

        return new JsonResponse($media->describe($article));
    }
}
