<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Settings\ModuleRegistry;
use App\Domains\Settings\ModuleRoutes;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * Module switches (Beheer > Modules) on the API addresses of Settings\ModuleRoutes: a module that is off refuses
 * writing, a part that is off refuses everything, and the order stays 401, 403, then 409.
 */
final class ModuleRoutesTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    public function test_every_rule_names_a_known_module_and_matches_a_route(): void
    {
        $uris = array_map(static fn (RouteDefinition $route): string => ltrim($route->uri(), '/'), Route::getRoutes()->getRoutes());
        foreach (ModuleRoutes::RULES as $rule) {
            $this->assertNotNull(ModuleRegistry::find($rule['module']), $rule['module']);
            foreach ($rule['paths'] as $path) {
                $request = Request::create('/'.str_replace('*', 'x', $path));
                $matches = array_filter($uris, static fn (string $uri): bool => Request::create('/'.preg_replace('/\{[^}]+\}/', 'x', $uri))->is($path) || $request->is($uri === '' ? '/' : $uri));
                $this->assertNotEmpty($matches, "{$rule['module']}: {$path} matches no route");
            }
        }
    }

    public function test_voorraad_off_refuses_writing_and_keeps_reading(): void
    {
        $admin = User::factory()->admin()->create();
        $this->modules(['voorraad' => false]);

        $this->actingAs($admin)->getJson('/api/suppliers')->assertOk();
        $this->postJson('/api/suppliers', ['name' => 'Bosta'])->assertStatus(409)->assertJsonPath('code', 'module_off');
        $this->postJson('/api/articles', [])->assertStatus(409);
        $this->postJson('/api/purchasing/orders', [])->assertStatus(409);

        $this->modules(['voorraad' => true]);
        $this->postJson('/api/suppliers', ['name' => 'Bosta', 'country' => 'Nederland', 'currency' => 'EUR', 'order_email' => 'bestel@bosta.example'])->assertCreated();
    }

    public function test_a_guest_gets_401_and_a_user_without_the_right_403_before_module_off(): void
    {
        $this->modules(['voorraad' => false]);

        $this->postJson('/api/suppliers', ['name' => 'Bosta'])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('klant')->create())->postJson('/api/suppliers', ['name' => 'Bosta'])->assertForbidden();
    }

    public function test_a_part_that_is_off_refuses_reading_too(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->getJson('/api/stock-counts')->assertOk();

        $this->modules(['voorraadtelling' => false]);
        $this->getJson('/api/stock-counts')->assertStatus(409)->assertJsonPath('code', 'module_off');
        $this->getJson('/api/stock/count-sheet')->assertStatus(409);
        // The module above stays usable.
        $this->getJson('/api/suppliers')->assertOk();

        // A part follows the module it belongs to.
        $this->modules(['voorraadtelling' => true, 'voorraad' => false]);
        $this->getJson('/api/stock-counts')->assertStatus(409);
    }

    public function test_plan_recognition_and_the_appointment_link_follow_their_part(): void
    {
        $this->modules(['plan-herkennen-ai' => false, 'afspraaklink' => false]);

        $this->actingAs(User::factory()->admin()->create())->postJson('/api/plan/analyze', [])->assertStatus(409);
        $this->getJson('/api/workorders/'.fake()->uuid().'/appointment-mail')->assertStatus(409);
        // Public: no session needed to get the refusal, and nothing about the work order is looked up.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/public/appointment')->assertStatus(409);

        $this->modules(['plan-herkennen-ai' => true, 'afspraaklink' => true]);
        $this->getJson('/api/public/appointment')->assertNotFound();
    }

    public function test_news_off_refuses_posting_but_marking_as_seen_keeps_working(): void
    {
        $this->modules(['nieuws' => false]);

        $this->actingAs(User::factory()->admin()->create())->postJson('/api/news', ['title' => 'Hallo', 'body' => 'Tekst', 'audience' => 'medewerkers'])->assertStatus(409);
        $this->postJson('/api/news/seen')->assertSuccessful();
        $this->getJson('/api/news')->assertOk();
    }

    public function test_webshop_off_closes_the_shop_api_for_writing(): void
    {
        $headers = [...$this->shopHeaders(), 'X-Shop-Visitor' => 'visitor-a'];
        $this->modules(['webshop' => false]);

        $this->postJson('/api/shop/stock-alerts', ['code' => 'SPR-1', 'email' => 'jan@example.nl'], $headers)->assertStatus(409);
        $this->postJson('/api/shop/orders', [], $headers)->assertStatus(409);
        $this->postJson('/api/shop/account/register', [], $headers)->assertStatus(409);
        // Shop insight counters are not shop writes of the customer: they keep counting.
        $this->postJson('/api/shop/search-misses', ['term' => 'sproeier'], $headers)->assertSuccessful();

        // Ordering and the stock alert are parts with their own switch.
        $this->modules(['webshop' => true, 'webshop-bestellen' => false, 'webshop-voorraadmelding' => false]);
        $this->postJson('/api/shop/orders', [], $headers)->assertStatus(409);
        $this->postJson('/api/shop/stock-alerts', ['code' => 'SPR-1', 'email' => 'jan@example.nl'], $headers)->assertStatus(409);
        $this->postJson('/api/shop/account/register', [], $headers)->assertUnprocessable();
    }

    /**
     * @param  array<string, bool>  $flags
     */
    private function modules(array $flags): void
    {
        app(Settings::class)->set('modules', $flags);
    }
}
