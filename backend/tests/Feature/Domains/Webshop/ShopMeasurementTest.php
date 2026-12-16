<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Audit\AuditEntry;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The Google Analytics and Clarity IDs of the shop: valid IDs are saved and handed to the shop, an invalid ID is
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
}
