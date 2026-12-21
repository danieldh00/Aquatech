<?php

namespace App\Domains\Monitoring\Health;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Proof that the scheduler runs (Melding: TAK-0314): a scheduled call writes the time every minute in the shared
 * cache (the database store in production, so the app container reads what the scheduler container wrote).
 */
final class SchedulerHeartbeat
{
    private const string KEY = 'health:scheduler-heartbeat';

    public function beat(): void
    {
        Cache::forever(self::KEY, CarbonImmutable::now()->getTimestamp());
    }

    /** Seconds since the last beat, or null when the scheduler never beat. */
    public function secondsSinceLastBeat(): ?int
    {
        $last = Cache::get(self::KEY);

        return is_int($last) ? max(0, CarbonImmutable::now()->getTimestamp() - $last) : null;
    }
}
