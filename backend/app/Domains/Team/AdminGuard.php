<?php

namespace App\Domains\Team;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the organisation manageable: there is always at least one active user with the right `beheer`.
 */
final class AdminGuard
{
    /**
     * True when this user is the only active user with the right `beheer`: disabling or demoting them would
     * leave nobody who can manage users and roles.
     */
    public function isLastActiveAdmin(User $user): bool
    {
        if (! $user->hasRight(Rights::MANAGE)) {
            return false;
        }

        return ! User::query()
            ->where('id', '!=', $user->id)
            ->whereNull('disabled_at')
            ->whereHas('role', fn (Builder $query) => $query->whereJsonContains('rights', Rights::MANAGE))
            ->exists();
    }

    /**
     * Runs a change that may remove an admin while holding a lock, so two requests cannot each remove
     * "the other" admin at the same time.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $change
     * @return TResult
     */
    public function serialized(Closure $change): mixed
    {
        return DB::transaction(static function () use ($change) {
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['team:admins']);

            return $change();
        });
    }
}
