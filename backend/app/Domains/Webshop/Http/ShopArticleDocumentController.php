<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Webshop\ShopVisibility;
use Illuminate\Http\Response;

/**
 * A public PDF of an article in the webshop catalogue, for the download on the product page (ADR 0060). Always an
 * attachment, with a content policy that allows nothing, like the download in the app (ADR 0041).
 */
final class ShopArticleDocumentController
{
    public function __invoke(string $article, string $document, ShopVisibility $visibility, ArticleMedia $media): Response
    {
        $found = $visibility->visible($article) ? $media->publicDocument($article, $document) : null;
        if ($found === null) {
            abort(404);
        }

        return new Response($found['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.str_replace(['"', '\\', "\r", "\n"], '', $found['name']).'"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
