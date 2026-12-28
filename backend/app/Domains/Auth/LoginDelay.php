<?php

namespace App\Domains\Auth;

use Illuminate\Support\Facades\Cache;

/**
 * Rising delay after repeated failed sign-ins (ASVS 2.2.1, Melding: TAK-0066), as the old app did: next to the limit per
 * minute, an account (per visitor) and a visitor (over all accounts) that keep failing must wait longer each time. A
 * visitor is an IPv4 address or the /64 network of an IPv6 address, so one address range cannot change address to
 * start again. A correct sign-in clears the account's count; a failure count also lapses after an hour without failures.
 * Wrong codes in the second step count per account over all visitors: whoever gets there knows the password (Melding: TAK-0531).
 */
final class LoginDelay
{
    /** Failures per account and visitor before the delay starts, and per visitor over all accounts (as the limiter per minute). */
    public const int FREE_PER_ACCOUNT = 5;

    public const int FREE_PER_VISITOR = 20;

    /** Wrong codes per account before the delay starts; at this number the owner gets a mail. */
    public const int FREE_CODES = 5;

    private const int FIRST_DELAY = 60;

    private const int MAX_DELAY = 900;

    private const int MEMORY_SECONDS = 3600;

    /** The visitor as the old app counted it: an IPv4 address, or the /64 network of an IPv6 address. */
    public static function visitor(?string $ip): string
    {
        $ip ??= '';
        $packed = @inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return $ip;
        }

        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return bin2hex(substr($packed, 0, 8)).'::/64';
    }

    /** Seconds this visitor still has to wait before trying this account again; 0 when it may try. */
    public function remaining(string $account, ?string $ip): int
    {
        $visitor = self::visitor($ip);

        return max(
            $this->remainingFor(self::accountKey($account, $visitor), self::FREE_PER_ACCOUNT),
            $this->remainingFor(self::visitorKey($visitor), self::FREE_PER_VISITOR),
        );
    }

    public function failed(string $account, ?string $ip): void
    {
        $visitor = self::visitor($ip);
        $this->hit(self::accountKey($account, $visitor));
        $this->hit(self::visitorKey($visitor));
    }

    public function passed(string $account, ?string $ip): void
    {
        Cache::forget(self::accountKey($account, self::visitor($ip)));
    }

    /** Seconds before a code may be tried again for this account, whoever tries; 0 when it may. */
    public function codeRemaining(string $userId): int
    {
        return $this->remainingFor(self::codeKey($userId), self::FREE_CODES);
    }

    /** Counts a wrong code and gives the number of wrong codes in a row. */
    public function codeFailed(string $userId): int
    {
        return $this->hit(self::codeKey($userId));
    }

    public function codePassed(string $userId): void
    {
        Cache::forget(self::codeKey($userId));
    }

    private function hit(string $key): int
    {
        /** @var array{count: int, at: int}|null $state */
        $state = Cache::get($key);
        $count = ($state['count'] ?? 0) + 1;
        Cache::put($key, ['count' => $count, 'at' => now()->getTimestamp()], self::MEMORY_SECONDS);

        return $count;
    }

    private function remainingFor(string $key, int $free): int
    {
        /** @var array{count: int, at: int}|null $state */
        $state = Cache::get($key);
        if ($state === null || $state['count'] <= $free) {
            return 0;
        }
        $delay = min(self::FIRST_DELAY * (2 ** ($state['count'] - $free - 1)), self::MAX_DELAY);

        return max(0, $state['at'] + (int) $delay - now()->getTimestamp());
    }

    private static function accountKey(string $account, string $visitor): string
    {
        return 'login-delay:account:'.hash('sha256', mb_strtolower(trim($account)).'|'.$visitor);
    }

    private static function codeKey(string $userId): string
    {
        return 'login-delay:code:'.$userId;
    }

    private static function visitorKey(string $visitor): string
    {
        return 'login-delay:visitor:'.hash('sha256', $visitor);
    }
}
