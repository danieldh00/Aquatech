<?php

namespace App\Domains\Webshop\Accounts;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Sign-ins of shop accounts (ADR 0048). The shop sends the token in the header X-Shop-Session. A session ends after
 * IDLE_DAYS without use or MAX_DAYS after sign-in, at sign-out, and when the account is disabled or its password changes.
 */
final class ShopSessions
{
    public const string HEADER = 'X-Shop-Session';

    public const int IDLE_DAYS = 30;

    public const int MAX_DAYS = 90;

    /** Starts a session; the token comes back once. */
    public function start(User $user): string
    {
        // Clears this account's expired sessions, so every sign-in does not leave one more row behind.
        ShopSession::query()->where('user_id', $user->id)
            ->where(fn ($query) => $query->where('expires_at', '<', now())->orWhere('last_used_at', '<', now()->subDays(self::IDLE_DAYS)))
            ->delete();
        $token = ShopSession::PREFIX.Str::random(48);
        $session = new ShopSession;
        $session->forceFill([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::MAX_DAYS),
        ])->save();

        return $token;
    }

    /** The signed-in account of this request, or null. A disabled account never counts. */
    public function userOf(Request $request): ?User
    {
        $session = $this->sessionOf($request);
        if ($session === null) {
            return null;
        }
        $user = User::query()->select(['id', 'name', 'email', 'phone', 'role_id', 'disabled_at', 'email_verified_at', 'two_factor_confirmed_at'])
            ->whereKey($session->user_id)->first();
        if ($user === null || $user->isDisabled()) {
            return null;
        }
        // Last use to the minute is enough and saves a write on every call.
        if ($session->last_used_at->lt(now()->subMinute())) {
            ShopSession::query()->whereKey($session->id)->update(['last_used_at' => now()]);
        }

        return $user;
    }

    public function end(Request $request): void
    {
        $session = $this->sessionOf($request);
        if ($session !== null) {
            ShopSession::query()->whereKey($session->id)->delete();
        }
    }

    /**
     * Ends every shop session of the account: a new password, a disabled account, or signing out everywhere.
     *
     * @return int the number of ended sessions
     */
    public function endAll(string $userId): int
    {
        return ShopSession::query()->where('user_id', $userId)->toBase()->delete();
    }

    /**
     * Removes every expired or long unused session (scheduled daily, routes/console.php). Sign-in only clears the
     * sessions of the account that signs in; this catches accounts that never come back.
     *
     * @return int the number of removed sessions
     */
    public function prune(): int
    {
        return ShopSession::query()
            ->where(fn ($query) => $query->where('expires_at', '<', now())->orWhere('last_used_at', '<', now()->subDays(self::IDLE_DAYS)))
            ->toBase()
            ->delete();
    }

    private function sessionOf(Request $request): ?ShopSession
    {
        $token = $request->header(self::HEADER);
        if (! is_string($token) || ! str_starts_with($token, ShopSession::PREFIX) || strlen($token) > 100) {
            return null;
        }

        return ShopSession::query()->select(['id', 'user_id', 'last_used_at'])
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->where('last_used_at', '>', now()->subDays(self::IDLE_DAYS))
            ->first();
    }
}
