<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Media\ArticleMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Which pictures still lack a small picture: how many in all and the next portion of article ids.
 */
final class ListThumbsPendingController
{
    public function __invoke(Request $request, ArticleMedia $media): JsonResponse
    {
        $after = $request->query('after');

        return new JsonResponse($media->thumbsPending(is_string($after) && Str::isUuid($after) ? $after : ''));
    }
}
