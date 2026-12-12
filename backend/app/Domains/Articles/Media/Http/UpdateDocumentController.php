<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Chooses whether a PDF may be offered for download in the shop.
 */
final class UpdateDocumentController
{
    public function __invoke(UpdateDocumentRequest $request, Article $article, string $document, ArticleMedia $media, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = $media->document($article, $document) ?? abort(404);

        ArticleDocument::query()->whereKey($found->id)->update(['public' => $request->boolean('public')]);
        $audit->record('articles.document_changed', $actor->id, ['article' => $article->code, 'public' => $request->boolean('public')]);

        return new JsonResponse($media->describe($article));
    }
}
