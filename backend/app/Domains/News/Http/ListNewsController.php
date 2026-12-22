<?php

namespace App\Domains\News\Http;

use App\Domains\News\Audience;
use App\Domains\News\LastSeen;
use App\Domains\News\NewsItem;
use App\Domains\News\ReleaseNotes;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The page Nieuws: pinned messages first, then the newest. Customers only see messages for everyone. The version log "Wat is nieuw in de app" comes along (only what this user may see). Each message
 * says whether it is new since the reader's previous visit; `unread` counts all of those, also beyond the list.
 */
final class ListNewsController
{
    /** The page shows the latest messages; older ones stay in the database. */
    private const int LIMIT = 50;

    public function __invoke(Request $request, LastSeen $lastSeen, ReleaseNotes $releases): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $since = $lastSeen->of($user);

        $items = Audience::limit(NewsItem::query(), $user)
            ->select(NewsItem::COLUMNS)
            ->orderByDesc('pinned')->orderByDesc('published_at')->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();

        $data = [];
        foreach ($items as $item) {
            $data[] = NewsData::from($item, $user->id, $since);
        }

        return new JsonResponse([
            'data' => $data,
            'releases' => $releases->visibleFor($user),
            'seen_release' => $lastSeen->seenRelease($user),
            'unread' => $lastSeen->unreadCount($user, $since),
            'seen_at' => $since->toIso8601ZuluString(),
            'can_post' => $user->hasRight('nieuws.bewerken'),
        ], headers: ['Cache-Control' => 'no-store']);
    }
}
