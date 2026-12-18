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

    /** The setting that holds the ceiling of the "Past bij" round (kind `related`). */
    public const string RELATED = 'relatedAiDailyItems';

    /** Takes one article of today; false when the ceiling is reached. `$setting` picks the ceiling (own counter per setting). */
    public function take(string $setting = 'descriptionBulkDailyItems'): bool
    {
        $key = $this->key($setting);
        Cache::add($key, 0, now()->addDays(2));
        $count = Cache::increment($key);
        if (is_int($count) && $count > $this->settings->int($setting)) {
            Cache::decrement($key);

            return false;
        }

        return true;
    }

    /** Gives back an article taken today, when the service itself failed. */
    public function release(string $setting = 'descriptionBulkDailyItems'): void
    {
        $used = Cache::get($this->key($setting), 0);
        if (is_int($used) && $used > 0) {
            Cache::decrement($this->key($setting));
        }
    }

    private function key(string $setting): string
    {
        // The description ceiling keeps its old key, so a counter of today survives the deploy.
        $kind = $setting === 'descriptionBulkDailyItems' ? 'bulk-day' : 'bulk-day:'.$setting;

        return 'articles:'.$kind.':'.$this->tenancy->id().':'.now('Europe/Amsterdam')->format('Y-m-d');
    }
}
