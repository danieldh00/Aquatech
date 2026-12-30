<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Media\ArticleMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Stores the smaller versions the browser made for the picture of an article: `thumb`, `medium` or both.
 */
final class StoreThumbController
{
    public function __invoke(UploadRequest $request, Article $article, ArticleMedia $media): JsonResponse
    {
        $problem = $media->setSizes($article, $request->sizedBytes(), $request->madeFrom());
        if ($problem !== null) {
            throw ValidationException::withMessages([$problem === 'medium_invalid' ? 'medium' : 'thumb' => [ArticleText::get($problem)]]);
        }

        return new JsonResponse($media->describe($article));
    }
}
