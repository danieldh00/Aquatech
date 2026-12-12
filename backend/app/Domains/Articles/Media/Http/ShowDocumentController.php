<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleMedia;
use Illuminate\Http\Response;

/**
 * Downloads a PDF. Always an attachment, never shown in the page, with a content policy that allows nothing.
 */
final class ShowDocumentController
{
    public function __invoke(Article $article, string $document, ArticleMedia $media): Response
    {
        $found = $media->document($article, $document) ?? abort(404);

        return new Response($media->documentBytes($found), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.str_replace(['"', '\\'], '', $found->name).'"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
