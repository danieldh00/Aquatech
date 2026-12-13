<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Media\ArticleMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Stores the small picture the browser made for the picture of an article.
 */
final class StoreThumbController
{
    public function __invoke(UploadRequest $request, Article $article, ArticleMedia $media): JsonResponse
    {
        $bytes = $request->thumbBytes();
        $problem = $bytes === null ? 'thumb_invalid' : $media->setThumb($article, $bytes);
        if ($problem !== null) {
            throw ValidationException::withMessages(['thumb' => [ArticleText::get($problem)]]);
        }

        return new JsonResponse($media->describe($article));
    }
}
