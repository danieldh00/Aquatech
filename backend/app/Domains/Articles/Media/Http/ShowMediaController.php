<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleMedia;
use Illuminate\Http\JsonResponse;

/**
 * The picture and the PDFs of an article, without their bytes.
 */
final class ShowMediaController
{
    public function __invoke(Article $article, ArticleMedia $media): JsonResponse
    {
        return new JsonResponse($media->describe($article));
    }
}
