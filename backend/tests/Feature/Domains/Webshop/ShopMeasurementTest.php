<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Audit\AuditEntry;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\MeasurementSettings;
use App\Domains\Webshop\Storefront\Models\ShopCookieNotice;
use App\Domains\Webshop\Storefront\Models\ShopPageState;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The measurement and advertising IDs of the shop: valid IDs are saved and handed to the shop, an invalid ID is
 * refused, and a tool whose module is off gets no ID in the shop.
 */
final class ShopMeasurementTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    public function test_the_ids_need_beheer(): void
    {
        $this->getJson('/api/webshop/measurement')->assertUnauthorized();
        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4', 'clarity_id' => null])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/webshop/measurement')->assertForbidden();
        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4', 'clarity_id' => null])->assertForbidden();
    }

    public function test_an_invalid_id_is_refused_and_a_valid_one_saved_and_audited(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/measurement')->assertOk()->assertJsonPath('measurement.analytics_id', '')->assertJsonPath('measurement.analytics_on', false);

        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'UA-12345-1', 'clarity_id' => null])->assertUnprocessable()->assertJsonValidationErrors('analytics_id');
        $this->putJson('/api/webshop/measurement', ['analytics_id' => null, 'clarity_id' => 'NOT VALID!'])->assertUnprocessable()->assertJsonValidationErrors('clarity_id');
        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4'])->assertUnprocessable()->assertJsonValidationErrors('clarity_id');

        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4', 'clarity_id' => 'k1l2m3n4o5'])->assertOk()
            ->assertJsonPath('measurement.analytics_id', 'G-ABC123DEF4')->assertJsonPath('measurement.clarity_id', 'k1l2m3n4o5');
        $this->assertSame(1, AuditEntry::query()->where('event', 'webshop.measurement_updated')->count());
        $this->putJson('/api/webshop/measurement', ['analytics_id' => null, 'clarity_id' => null])->assertOk()->assertJsonPath('measurement.analytics_id', '');
    }

    public function test_the_shop_gets_an_id_only_when_its_module_is_on(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $headers = $this->shopHeaders();
        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4', 'clarity_id' => 'k1l2m3n4o5'])->assertOk();

        // Saved but both modules are off (default): nothing loads.
        $this->getJson('/api/shop/content', $headers)->assertOk()->assertJsonPath('measurement.analytics_id', null)->assertJsonPath('measurement.clarity_id', null);

        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-analytics' => true]);
        $this->getJson('/api/shop/content', $headers)->assertOk()->assertJsonPath('features.analytics', true)
            ->assertJsonPath('measurement.analytics_id', 'G-ABC123DEF4')->assertJsonPath('measurement.clarity_id', null);
    }

    public function test_the_advertising_ids_are_checked_and_saved_without_touching_the_others(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4', 'clarity_id' => 'k1l2m3n4o5'])->assertOk();

        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4', 'clarity_id' => null, 'ads_id' => '123456789', 'ads_label' => 'AbC-dEf'])->assertUnprocessable()->assertJsonValidationErrors('ads_id');
        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4', 'clarity_id' => null, 'ads_id' => 'AW-123456789', 'ads_label' => null])->assertUnprocessable()->assertJsonValidationErrors('ads_label');
        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4', 'clarity_id' => null, 'ads_id' => 'AW-123456789', 'ads_label' => 'a"><script>'])->assertUnprocessable()->assertJsonValidationErrors('ads_label');
        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4', 'clarity_id' => null, 'tag_manager_id' => 'G-ABC123DEF4'])->assertUnprocessable()->assertJsonValidationErrors('tag_manager_id');

        $this->putJson('/api/webshop/measurement', ['analytics_id' => 'G-ABC123DEF4', 'clarity_id' => null, 'ads_id' => 'AW-123456789', 'ads_label' => 'AbC-dEf', 'tag_manager_id' => 'GTM-ABC1234'])->assertOk()
            ->assertJsonPath('measurement.ads_id', 'AW-123456789')->assertJsonPath('measurement.ads_label', 'AbC-dEf')->assertJsonPath('measurement.tag_manager_id', 'GTM-ABC1234')
            ->assertJsonPath('measurement.ads_on', false)->assertJsonPath('measurement.tag_manager_on', false);
        // A screen that is still open from before the update sends only the two old fields.
        $this->putJson('/api/webshop/measurement', ['analytics_id' => null, 'clarity_id' => null])->assertOk()->assertJsonPath('measurement.ads_id', 'AW-123456789');
    }

    public function test_tag_manager_takes_the_place_of_google_ads_in_the_shop(): void
    {
        app(MeasurementSettings::class)->save(['ads_id' => 'AW-123456789', 'ads_label' => 'AbC-dEf', 'tag_manager_id' => 'GTM-ABC1234']);
        // A new instance per state, as in a new request: the settings remember what they read.
        $with = static function (string ...$modules): array {
            app(Settings::class)->set('modules', ['webshop' => true, ...array_fill_keys($modules, true)]);
            $ids = app(MeasurementSettings::class)->forShop();

            return [$ids['ads_id'], $ids['ads_label'], $ids['tag_manager_id']];
        };

        $this->assertSame([null, null, null], $with());
        $this->assertSame(['AW-123456789', 'AbC-dEf', null], $with('webshop-ads'));
        $this->assertSame([null, null, 'GTM-ABC1234'], $with('webshop-ads', 'webshop-tagmanager'));
    }

    public function test_the_shop_opens_to_the_advertising_hosts_only_when_advertising_is_on(): void
    {
        $this->assertStringNotContainsString('doubleclick', ShopPageState::csp('G-ABC123DEF4', 'k1l2m3n4o5'));
        $policy = ShopPageState::csp('', '', true);
        $this->assertStringContainsString("script-src 'self' https://www.googletagmanager.com https://www.googleadservices.com https://googleads.g.doubleclick.net https://www.google.com;", $policy);
        $this->assertStringContainsString('https://googleads.g.doubleclick.net', $policy);
        $this->assertStringContainsString('frame-src https://www.googletagmanager.com', $policy);
        $this->assertStringNotContainsString('unsafe-eval', $policy);
    }

    public function test_the_legal_texts_name_advertising_only_when_it_is_on(): void
    {
        $services = ['analytics' => true, 'clarity' => false, 'captcha' => false, 'guestOrders' => false, 'onlinePayment' => false];
        $without = ShopCookieNotice::body([], $services);
        $this->assertStringContainsString('We gebruiken geen marketing- of advertentiecookies', $without);
        $this->assertStringNotContainsString('Google Ads', $without);

        $direct = ShopCookieNotice::body([], [...$services, 'ads' => true]);
        $this->assertStringContainsString('_gcl_au', $direct);
        $this->assertStringNotContainsString('We gebruiken geen marketing', $direct);
        $this->assertStringNotContainsString('Google Tag Manager', $direct);
        $this->assertStringContainsString('Google Tag Manager', ShopCookieNotice::body([], [...$services, 'tagManager' => true]));
    }
}
