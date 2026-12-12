<?php

namespace App\Domains\News\Http;

use App\Domains\News\NewsItem;
use Carbon\CarbonImmutable;

/**
 * The fields of a message the API returns. Never the whole model.
 */
final class NewsData
{
    /**
     * @param  CarbonImmutable|null  $seenAt  last visit of the reader; null = everything counts as seen
     * @return array{id: string, title: string, body: string, audience: string, pinned: bool, author_name: string, published_at: string, updated_at: string|null, is_new: bool}
     */
    public static function from(NewsItem $item, ?string $readerId = null, ?CarbonImmutable $seenAt = null): array
    {
        return [
            'id' => $item->id,
            'title' => $item->title,
            'body' => $item->body,
            'audience' => $item->audience,
            'pinned' => $item->pinned,
            'author_name' => $item->author_name,
            'published_at' => $item->published_at->toIso8601ZuluString(),
            'updated_at' => $item->updated_at?->toIso8601ZuluString(),
            'is_new' => $seenAt !== null && $item->author_id !== $readerId && $item->published_at->greaterThan($seenAt),
        ];
    }
}
