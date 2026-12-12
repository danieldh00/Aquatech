<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Removes a PDF of an article.
 */
final class DeleteDocumentController
{
    public function __invoke(Request $request, Article $article, string $document, ArticleMedia $media, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = $media->document($article, $document) ?? abort(404);

        ArticleDocument::query()->whereKey($found->id)->delete();
        $audit->record('articles.document_removed', $actor->id, ['article' => $article->code]);

        return new Response(status: 204);
    }
}
