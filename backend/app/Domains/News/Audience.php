<?php

namespace App\Domains\News;

use App\Domains\Team\Rights;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who reads what: staff see every message, customers (and a user without a role) only the messages for everyone.
 */
final class Audience
{
    public const string STAFF = 'medewerkers';

    public const string EVERYONE = 'iedereen';

    /** @var list<string> */
    public const array ALL = [self::STAFF, self::EVERYONE];

    /** Expects the relation `role` to be loaded (or loads it once). */
    public static function readsStaffNews(User $user): bool
    {
        return $user->loadMissing('role')->role?->kind === Rights::KIND_STAFF;
    }

    /**
     * Limits a news query to what this user may read.
     *
     * @param  Builder<NewsItem>  $query
     * @return Builder<NewsItem>
     */
    public static function limit(Builder $query, User $user): Builder
    {
        return self::readsStaffNews($user) ? $query : $query->where('audience', self::EVERYONE);
    }
}
