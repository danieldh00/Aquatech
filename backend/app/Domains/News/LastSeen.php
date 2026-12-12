<?php

namespace App\Domains\News;

use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * "New since your previous visit": the moment a user last opened the page Nieuws. Without a visit, everything
 * since the account was created counts as new.
 */
final class LastSeen
{
    public function of(User $user): CarbonImmutable
    {
        $seen = NewsRead::query()->where('user_id', $user->id)->value('seen_at');
        if (is_string($seen) || $seen instanceof DateTimeInterface) {
            return CarbonImmutable::parse($seen);
        }
        $created = $user->getAttribute('created_at');

        return $created instanceof DateTimeInterface ? CarbonImmutable::instance($created) : CarbonImmutable::createFromTimestamp(0);
    }

    /** Everything up to now is seen. */
    public function markNow(User $user): void
    {
        NewsRead::query()->updateOrCreate(['user_id' => $user->id], ['seen_at' => now()]);
    }

    /** Number of messages this user may read that were published after the visit, not counting their own. */
    public function unreadCount(User $user, CarbonImmutable $since): int
    {
        return Audience::limit(NewsItem::query(), $user)
            ->where('published_at', '>', $since)
            ->where(fn (Builder $query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $user->id))
            ->count();
    }
}
