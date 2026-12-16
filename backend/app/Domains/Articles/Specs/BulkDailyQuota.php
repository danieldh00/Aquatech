<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Settings\Settings;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Cache;

/**
 * The daily ceiling of the bulk rounds over articles (setting `descriptionBulkDailyItems`). It is separate from the
 * general AI ceiling (`aiDailyLimit`): a bulk round does not eat the requests of the planner and the single lookups.
 * Counted in the cache per calendar day (Europe/Amsterdam).
 */
final class BulkDailyQuota
{
    public function __construct(private readonly Settings $settings, private readonly Tenancy $tenancy) {}

    /** Takes one article of today; false when the ceiling is reached. */
    public function take(): bool
    {
        $key = $this->key();
        Cache::add($key, 0, now()->addDays(2));
        $count = Cache::increment($key);
        if (is_int($count) && $count > $this->settings->int('descriptionBulkDailyItems')) {
            Cache::decrement($key);

            return false;
        }

        return true;
    }

    /** Gives back an article taken today, when the service itself failed. */
    public function release(): void
    {
        $used = Cache::get($this->key(), 0);
        if (is_int($used) && $used > 0) {
            Cache::decrement($this->key());
        }
    }

    private function key(): string
    {
        return 'articles:bulk-day:'.$this->tenancy->id().':'.now('Europe/Amsterdam')->format('Y-m-d');
    }
}
