<?php

namespace App\Domains\Team;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the organisation manageable: there is always at least one user with the right `beheer` who can sign in and work. Somebody
 * who never accepted the invitation does not count (Melding: TAK-0531).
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

        return ! $this->workingAdmins()->where('id', '!=', $user->id)->exists();
    }

    /**
     * The users who can manage the organisation now: active, with the right `beheer` and past their first password.
     *
     * @return Builder<User>
     */
    public function workingAdmins(): Builder
    {
        return User::query()
            ->whereNull('disabled_at')->where('must_change_password', false)
            ->whereHas('role', fn (Builder $query) => $query->whereJsonContains('rights', Rights::MANAGE));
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
