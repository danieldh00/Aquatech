<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Articles\Media\PictureSize;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A picture of an article: the one whose hash is in `v`, else the main one; with `size=thumb` its small version. The hash is the ETag, so a browser asks again
 * every time and gets 304 while nothing changed.
 */
final class ShowImageController
{
    public function __invoke(Request $request, Article $article, ArticleMedia $media): Response
    {
        $hash = $request->query('v');
        $image = $media->imageOfArticle($article->id, $request->query('size') === PictureSize::Small->value ? PictureSize::Small : null, is_string($hash) && preg_match('/\A[0-9a-f]{64}\z/', $hash) === 1 ? $hash : '');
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
