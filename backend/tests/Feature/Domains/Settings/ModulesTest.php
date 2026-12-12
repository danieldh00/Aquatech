<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Audit\AuditEntry;
use App\Domains\Settings\ModuleRegistry;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use LogicException;
use Tests\TestCase;

final class ModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401_and_user_without_beheer_403(): void
    {
        $this->getJson('/api/admin/modules')->assertUnauthorized();
        $this->putJson('/api/admin/modules', ['flags' => ['nieuws' => false]])->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/admin/modules')->assertForbidden();
        $this->putJson('/api/admin/modules', ['flags' => ['nieuws' => false]])->assertForbidden();
        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_a_single_module_has_no_route_of_its_own(): void
    {
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/modules/nieuws')->assertNotFound();
    }

    public function test_overview_lists_every_switch_without_what_does_not_come_along(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/modules')->assertOk();

        $keys = $response->json('data.*.key');
        $this->assertIsArray($keys);
        $this->assertSame(array_keys(ModuleRegistry::all()), $keys);
        foreach (['uitbesteden', 'hoofdbeheer', 'beheer'] as $absent) {
            $this->assertNotContains($absent, $keys);
        }
        $response->assertJsonPath('categories.0', ['key' => 'verkoop', 'label' => 'Verkoop']);
        $aiConnection = collect((array) $response->json('data'))->firstWhere('key', 'ai-koppeling');
        $this->assertIsArray($aiConnection);
        $this->assertSame(['default' => false, 'enabled' => false, 'on' => false], array_intersect_key($aiConnection, ['default' => 0, 'enabled' => 0, 'on' => 0]));
    }

    public function test_update_rejects_unknown_keys_and_non_booleans_all_or_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson('/api/admin/modules', [])->assertUnprocessable()->assertJsonValidationErrors('flags');
        $this->putJson('/api/admin/modules', ['flags' => 'nieuws'])->assertUnprocessable()->assertJsonValidationErrors('flags');
        $this->putJson('/api/admin/modules', ['flags' => ['nieuws' => false, 'uitbesteden' => true]])
            ->assertUnprocessable()->assertJsonValidationErrors('flags.uitbesteden');
        $this->putJson('/api/admin/modules', ['flags' => ['nieuws' => 'nee']])->assertUnprocessable()->assertJsonValidationErrors('flags.nieuws');

        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_update_switches_and_writes_the_audit_log(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->putJson('/api/admin/modules', ['flags' => ['nieuws' => false, 'ai-koppeling' => true, 'offertes' => true]])
            ->assertOk();

        $entry = AuditEntry::query()->where('event', 'modules.updated')->where('user_id', $admin->id)->sole();
        $this->assertSame(['on' => 'ai-koppeling', 'off' => 'nieuws'], $entry->context);
        $modules = app(Modules::class);
        $this->assertFalse($modules->isOn('nieuws'));
        $this->assertTrue($modules->isOn('ai-koppeling'));
        $this->getJson('/api/me')->assertJsonPath('modules.nieuws', false)->assertJsonPath('modules.ai-koppeling', true);

        // Nothing changes: no new audit row.
        $this->putJson('/api/admin/modules', ['flags' => ['nieuws' => false]])->assertOk();
        $this->assertSame(1, AuditEntry::query()->where('event', 'modules.updated')->count());
    }

    public function test_a_part_follows_its_module_and_needs_the_module_it_needs(): void
    {
        $modules = app(Modules::class);
        $this->assertTrue($modules->isOn('etiketten'));
        $this->assertTrue($modules->isOn('visma'));
        $this->assertFalse($modules->isOn('webshop-gast'), 'the webshop is off by default, so its parts are off');

        app(Settings::class)->set('modules', ['voorraad' => false, 'facturen' => false, 'webshop' => true]);
        $modules = app(Modules::class);

        $this->assertFalse($modules->isOn('etiketten'));
        $this->assertFalse($modules->isOn('visma'));
        $this->assertTrue($modules->isOn('webshop-gast'));
        $this->assertTrue($modules->switches()['etiketten'], 'the own switch of a part stays as it was');
    }

    public function test_an_unknown_module_is_a_programming_error(): void
    {
        $this->expectException(LogicException::class);
        app(Modules::class)->isOn('bestaat-niet');
    }

    public function test_middleware_refuses_writing_while_the_module_is_off_and_keeps_reading(): void
    {
        Route::middleware('module:visma')->match(['get', 'post'], '/api/test-module', fn (): JsonResponse => new JsonResponse(['ok' => true]));

        $this->postJson('/api/test-module')->assertOk();

        app(Settings::class)->set('modules', ['facturen' => false]);

        $this->postJson('/api/test-module')->assertStatus(409)->assertJsonPath('code', 'module_off');
        $this->getJson('/api/test-module')->assertOk();
    }
}
