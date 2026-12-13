<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleRelated;
use Illuminate\Http\JsonResponse;

/**
 * Builds the answer of the "Past bij" list in two queries.
 */
final class RelatedResponse
{
    /** At most this many related articles per article, as in the old application. */
    public const MAX_LINKS = 8;

    public function make(Article $article): JsonResponse
    {
        $links = ArticleRelated::query()->where('article_id', $article->id)->orderBy('sort')->get(['related_id', 'sort']);
        $articles = Article::query()->whereIn('id', $links->pluck('related_id'))->get(['id', 'code', 'name', 'archived_at'])->keyBy('id');
        $related = [];
        foreach ($links as $link) {
            $other = $articles->get($link->related_id);
            if ($other !== null) {
                $related[] = ['id' => $other->id, 'code' => $other->code, 'name' => $other->name, 'archived' => $other->archived_at !== null];
            }
        }

        return new JsonResponse(['related' => $related, 'max' => self::MAX_LINKS]);
    }
}
