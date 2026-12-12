<?php

namespace App\Domains\News\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\News\NewsItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Removes a message.
 */
final class DeleteNewsController
{
    public function __invoke(Request $request, NewsItem $item, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $item->delete();
        $audit->record('news.deleted', $actor->id, ['news' => $item->id]);

        return new Response(status: 204);
    }
}
