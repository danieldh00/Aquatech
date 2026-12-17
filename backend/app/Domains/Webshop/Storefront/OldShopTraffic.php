<?php

namespace App\Domains\Webshop\Storefront;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Counts the requests that still reach the old Node storefront (Melding: TAK-0183), for the monitoring check
 * `oude-winkel-verkeer` in Beheer > Systeem > Bewaking. nginx mirrors every such request (the emergency hand-over
 *
 * @old_shop and the view models on :8082) to /__old-shop-seen; this keeps a count per hour for a day and the last
 * few addresses (path only, never the query: it can hold a guest token).
 */
final class OldShopTraffic
{
    /** How many hours the check looks back. */
    public const int HOURS = 24;

    /** How many recent addresses are kept. */
    private const int RECENT = 5;

    private const string PREFIX = 'old-shop-traffic:';

    /**
     * Counts one request.
     *
     * @param  string  $uri  The address the old storefront received (with or without query).
     */
    public function record(string $uri): void
    {
        $now = CarbonImmutable::now('UTC');
        $key = self::PREFIX.$now->format('YmdH');
        $cache = Cache::store();
        $cache->add($key, 0, $now->addHours(self::HOURS + 2));
        $cache->increment($key);

        $path = mb_substr(explode('?', $uri, 2)[0], 0, 200);
        $recent = $cache->get(self::PREFIX.'recent');
        $list = is_array($recent) ? array_values(array_filter($recent, is_array(...))) : [];
        array_unshift($list, ['path' => $path, 'at' => $now->toIso8601String()]);
        $cache->put(self::PREFIX.'recent', array_slice($list, 0, self::RECENT), $now->addHours(self::HOURS + 2));
    }

    /**
     * The requests of the last day.
     *
     * @return array{count: int, recent: list<array{path: string, at: string}>}
     */
    public function summary(): array
    {
        $now = CarbonImmutable::now('UTC');
        $cache = Cache::store();
        $count = 0;
        for ($hour = 0; $hour < self::HOURS; $hour++) {
            $value = $cache->get(self::PREFIX.$now->subHours($hour)->format('YmdH'));
            $count += is_numeric($value) ? (int) $value : 0;
        }
        $since = $now->subHours(self::HOURS);
        $recent = [];
        $stored = $cache->get(self::PREFIX.'recent');
        foreach (is_array($stored) ? $stored : [] as $entry) {
            if (is_array($entry) && is_string($entry['path'] ?? null) && is_string($entry['at'] ?? null)
                && CarbonImmutable::parse($entry['at'])->greaterThan($since)) {
                $recent[] = ['path' => $entry['path'], 'at' => $entry['at']];
            }
        }

        return ['count' => $count, 'recent' => $recent];
    }
}
