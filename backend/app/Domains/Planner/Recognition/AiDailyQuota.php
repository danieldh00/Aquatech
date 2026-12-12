<?php

namespace App\Domains\Planner\Recognition;

use App\Domains\Settings\Settings;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Cache;

/**
 * The daily ceiling of AI recognitions of the organisation (setting `aiDailyLimit`, as in the old application). Counted
 * in the cache per calendar day (Europe/Amsterdam); a stored recognition costs nothing and does not count.
 */
final class AiDailyQuota
{
    public function __construct(private readonly Settings $settings, private readonly Tenancy $tenancy) {}

    public function remaining(): int
    {
        return max(0, $this->settings->int('aiDailyLimit') - $this->used());
    }

    /** Takes one recognition of today; false when the ceiling is reached. */
    public function take(): bool
    {
        $key = $this->key();
        Cache::add($key, 0, now()->addDays(2));
        $count = Cache::increment($key);
        if (is_int($count) && $count > $this->settings->int('aiDailyLimit')) {
            Cache::decrement($key);

            return false;
        }

        return true;
    }

    /** Gives back a recognition taken today, when the AI read nothing. */
    public function release(): void
    {
        if ($this->used() > 0) {
            Cache::decrement($this->key());
        }
    }

    private function used(): int
    {
        $value = Cache::get($this->key(), 0);

        return is_int($value) ? $value : 0;
    }

    private function key(): string
    {
        return 'planner:ai-day:'.$this->tenancy->id().':'.now('Europe/Amsterdam')->format('Y-m-d');
    }
}
