<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Settings\Settings;
use Illuminate\Support\Facades\Cache;

/**
 * Reads the switch of a shop page (`shopVueProduct`, `shopVueBrowse`) on every shop request. A request to the
 * database costs a connection per PHP request (several ms) and every visit of a shop page pays it, so the answer is
 * kept in the file cache for a few seconds: switching a page on or off takes effect within `shop.switch_cache_seconds`
 * (default 5). 0 turns the cache off (tests).
 */
final class ShopSwitch
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Whether the page behind the switch is drawn by Vue.
     *
     * @param  string  $key  The boolean setting, e.g. shopVueBrowse.
     * @return bool True when the switch is on.
     */
    public function on(string $key): bool
    {
        $seconds = config()->integer('shop.switch_cache_seconds', 5);
        if ($seconds <= 0) {
            return $this->settings->bool($key);
        }

        return (bool) Cache::store('file')->remember('shop-switch:'.$key, $seconds, fn (): int => $this->settings->bool($key) ? 1 : 0);
    }
}
