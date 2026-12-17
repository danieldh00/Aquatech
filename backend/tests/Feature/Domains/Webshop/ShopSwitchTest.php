<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Storefront\ShopSwitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The switch reader of the shop pages (Melding: TAK-0155): reads the setting, and keeps the answer for a few seconds
 * so a shop request does not need a database connection.
 */
final class ShopSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_without_cache_a_changed_switch_counts_at_once(): void
    {
        config(['shop.switch_cache_seconds' => 0]);
        app(Settings::class)->set('shopVueBrowse', false);
        $this->assertFalse($this->switch()->on('shopVueBrowse'));
        app(Settings::class)->set('shopVueBrowse', true);
        $this->assertTrue($this->switch()->on('shopVueBrowse'));
    }

    public function test_with_cache_the_answer_is_kept_until_it_expires(): void
    {
        config(['shop.switch_cache_seconds' => 5]);
        app(Settings::class)->set('shopVueBrowse', false);
        Cache::store('file')->forget('shop-switch:shopVueBrowse');
        $this->assertFalse($this->switch()->on('shopVueBrowse'));
        app(Settings::class)->set('shopVueBrowse', true);
        $this->assertFalse($this->switch()->on('shopVueBrowse'), 'kept for a few seconds');
        Cache::store('file')->forget('shop-switch:shopVueBrowse');
        $this->assertTrue($this->switch()->on('shopVueBrowse'));
        Cache::store('file')->forget('shop-switch:shopVueBrowse');
    }

    /** A reader with its own Settings instance, like a new request has. */
    private function switch(): ShopSwitch
    {
        return new ShopSwitch(new Settings);
    }
}
