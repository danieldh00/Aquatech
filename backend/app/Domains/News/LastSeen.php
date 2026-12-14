<?php

namespace App\Domains\News;

use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * "New since your previous visit": the moment a user last opened the page Nieuws, and the newest version of the
 * version log they saw then. Without a visit, everything since the account was created counts as new.
 */
final class LastSeen
{
    /** @var array<string, array{seen_at: mixed, seen_release: string|null}|null> the visit per user, one query each per instance */
    private array $visits = [];

    public function __construct(private readonly ReleaseNotes $releases) {}

    public function of(User $user): CarbonImmutable
    {
        $seen = $this->visit($user)['seen_at'] ?? null;
        if (is_string($seen) || $seen instanceof DateTimeInterface) {
            return CarbonImmutable::parse($seen);
        }

        return $this->created($user) ?? CarbonImmutable::createFromTimestamp(0);
    }

    /** The version of the log the user saw at their last visit; null = never looked. */
    public function seenRelease(User $user): ?string
    {
        return $this->visit($user)['seen_release'] ?? null;
    }

    /** Everything up to now is seen, including the newest version of the log. */
    public function markNow(User $user): void
    {
        NewsRead::query()->updateOrCreate(['user_id' => $user->id], ['seen_at' => now(), 'seen_release' => $this->releases->latestVersion()]);
        unset($this->visits[$user->id]);
    }

    /** Messages this user may read that were published after the visit (not their own) plus new versions of the log. */
    public function unreadCount(User $user, CarbonImmutable $since): int
    {
        $messages = Audience::limit(NewsItem::query(), $user)
            ->where('published_at', '>', $since)
            ->where(fn (Builder $query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $user->id))
            ->count();

        return $messages + $this->releases->unreadCount($user, $this->seenRelease($user), $this->created($user));
    }

    private function created(User $user): ?CarbonImmutable
    {
        $created = $user->getAttribute('created_at');

        return $created instanceof DateTimeInterface ? CarbonImmutable::instance($created) : null;
    }

    /**
     * @return array{seen_at: mixed, seen_release: string|null}|null
     */
    private function visit(User $user): ?array
    {
        if (! array_key_exists($user->id, $this->visits)) {
            $row = NewsRead::query()->where('user_id', $user->id)->first(['seen_at', 'seen_release']);
            $this->visits[$user->id] = $row === null ? null : ['seen_at' => $row->getRawOriginal('seen_at'), 'seen_release' => $row->seen_release];
        }

        return $this->visits[$user->id];
    }
}
