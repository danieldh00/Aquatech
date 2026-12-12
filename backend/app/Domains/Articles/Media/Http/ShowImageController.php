<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The picture of an article. The hash is the ETag, so a browser asks again every time and gets 304 while nothing changed.
 */
final class ShowImageController
{
    public function __invoke(Request $request, Article $article, ArticleMedia $media): Response
    {
        $image = $media->image($article);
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
