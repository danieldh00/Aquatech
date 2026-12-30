<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Articles\Media\PictureSize;
use App\Domains\Webshop\ShopVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The picture of an article in the webshop catalogue, for the server-rendered shop (ADR 0060). The shop asks for it
 * once per hash from the catalogue and keeps it; an ETag answers a repeat with 304. `?size=klein` gives the small
 * picture for the cards when there is one.
 */
final class ShopArticleImageController
{
    public function __invoke(Request $request, string $article, ShopVisibility $visibility, ArticleMedia $media): Response
    {
        $image = $visibility->visible($article) ? $media->imageOfArticle($article, $request->query('size') === 'klein' ? PictureSize::Small : null) : null;
        if ($image === null) {
            abort(404);
        }
        $etag = '"'.$image['hash'].'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'private, no-cache', 'X-Content-Type-Options' => 'nosniff'];
        if ($request->header('If-None-Match') === $etag) {
            return new Response('', 304, $headers);
        }

        return new Response($image['bytes'], 200, [...$headers, 'Content-Type' => $image['mime']]);
    }
}
