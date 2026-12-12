<?php

namespace App\Domains\News\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\News\NewsItem;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Changes title, text, audience and pinning of a message. The publication moment stays, so it does not count as
 * new again; a change never sends mail.
 */
final class UpdateNewsController
{
    public function __invoke(NewsRequest $request, NewsItem $item, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $item->fill([
            'title' => $request->title(),
            'body' => $request->body(),
            'audience' => $request->audience(),
            'pinned' => $request->pinned(),
        ])->save();

        $audit->record('news.updated', $actor->id, ['news' => $item->id, 'audience' => $item->audience]);

        return new JsonResponse(['data' => NewsData::from($item)]);
    }
}
