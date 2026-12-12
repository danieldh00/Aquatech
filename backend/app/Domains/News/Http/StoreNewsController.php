<?php

namespace App\Domains\News\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\News\NewsItem;
use App\Domains\News\NewsMailer;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Places a message. With `mail` it also goes by e-mail to the colleagues (never to customers).
 */
final class StoreNewsController
{
    public function __invoke(NewsRequest $request, NewsMailer $mailer, AuditLog $audit): JsonResponse
    {
        /** @var User $author */
        $author = $request->user();

        $item = new NewsItem;
        $item->forceFill([
            'title' => $request->title(),
            'body' => $request->body(),
            'audience' => $request->audience(),
            'pinned' => $request->pinned(),
            'author_id' => $author->id,
            'author_name' => $author->name,
            'published_at' => now(),
        ])->save();

        $mailed = $request->mail() ? $mailer->toColleagues($item, $author) : null;
        $audit->record('news.created', $author->id, ['news' => $item->id, 'audience' => $item->audience, 'mailed' => $mailed ?? 0]);

        return new JsonResponse(['data' => NewsData::from($item), 'mailed' => $mailed], 201);
    }
}
