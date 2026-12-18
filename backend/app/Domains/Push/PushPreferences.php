<?php

namespace App\Domains\Push;

use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The choices of a user for push notifications (Melding: TAK-0146), kept under `push` in the user's preferences: per
 * kind on or off (default on) and quiet hours (no notifications between 21:00 and 07:00, Amsterdam time; what comes
 * in that time arrives at 07:00).
 */
final class PushPreferences
{
    public const int QUIET_FROM = 21;

    public const int QUIET_UNTIL = 7;

    private const string KEY = 'push';

    private const string QUIET = 'stil';

    public static function wants(User $user, PushTopic $topic): bool
    {
        if ($topic === PushTopic::Test) {
            return true;
        }
        $stored = self::stored($user)[$topic->value] ?? null;

        return is_bool($stored) ? $stored : true;
    }

    public static function quiet(User $user): bool
    {
        return (self::stored($user)[self::QUIET] ?? false) === true;
    }

    /**
     * Stores the given choices (only what is given).
     *
     * @param  array<string, bool>  $topics  kind => on
     */
    public static function update(User $user, array $topics, ?bool $quiet): void
    {
        $push = self::stored($user);
        foreach ($topics as $key => $on) {
            if (PushTopic::tryFrom($key) !== null) {
                $push[$key] = $on;
            }
        }
        if ($quiet !== null) {
            $push[self::QUIET] = $quiet;
        }
        $preferences = $user->preferences ?? [];
        $preferences[self::KEY] = $push;
        $user->preferences = $preferences;
        $user->save();
    }

    /**
     * When a notification for this user may go: now (null) or at the end of the quiet hours.
     */
    public static function sendAt(User $user, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        if (! self::quiet($user)) {
            return null;
        }
        $now = ($now ?? CarbonImmutable::now())->setTimezone('Europe/Amsterdam');
        if ($now->hour >= self::QUIET_UNTIL && $now->hour < self::QUIET_FROM) {
            return null;
        }
        $morning = $now->setTime(self::QUIET_UNTIL, 0);

        return $now->hour >= self::QUIET_FROM ? $morning->addDay() : $morning;
    }

    /**
     * @return array<string, mixed>
     */
    private static function stored(User $user): array
    {
        $push = ($user->preferences ?? [])[self::KEY] ?? null;
        $stored = [];
        foreach (is_array($push) ? $push : [] as $key => $value) {
            if (is_string($key)) {
                $stored[$key] = $value;
            }
        }

        return $stored;
    }
}
