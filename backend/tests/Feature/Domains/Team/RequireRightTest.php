<?php

namespace Tests\Feature\Domains\Team;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The route middleware `right:<key>` on a route like every future feature route.
 */
final class RequireRightTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware(['api', 'auth:sanctum', 'right:planning'])->get('/api/test-planning', fn () => ['ok' => true]);
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/test-planning')->assertUnauthorized();
    }

    public function test_role_with_the_right_passes(): void
    {
        $this->actingAs(User::factory()->withRole('planner')->create())->getJson('/api/test-planning')->assertOk();
    }

    public function test_role_without_the_right_gets_403(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->create())
            ->getJson('/api/test-planning')
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');
    }

    public function test_the_level_follows_the_method(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'right:planning'])->match(['post', 'put', 'patch', 'delete'], '/api/test-planning', fn () => ['ok' => true]);

        $this->actingAs(User::factory()->withRights('planning.inzien')->create());
        $this->getJson('/api/test-planning')->assertOk();
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $this->json($method, '/api/test-planning')->assertForbidden()->assertJsonPath('code', 'forbidden');
        }

        $this->actingAs(User::factory()->withRights('planning.bewerken')->create());
        $this->getJson('/api/test-planning')->assertOk();
        $this->postJson('/api/test-planning')->assertOk();
    }

    public function test_an_exact_right_and_a_choice_of_rights(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'right:planning.volledig'])->get('/api/test-exact', fn () => ['ok' => true]);
        Route::middleware(['api', 'auth:sanctum', 'right:planning|magazijn'])->get('/api/test-choice', fn () => ['ok' => true]);

        $this->actingAs(User::factory()->withRights('planning.bewerken')->create());
        $this->getJson('/api/test-exact')->assertForbidden();
        $this->getJson('/api/test-choice')->assertOk();
        $this->actingAs(User::factory()->withRights('magazijn.inzien')->create())->getJson('/api/test-choice')->assertOk();
        $this->actingAs(User::factory()->withRights('klanten.volledig')->create())->getJson('/api/test-choice')->assertForbidden();
    }

    public function test_user_rights_follow_the_role_and_its_needs(): void
    {
        $planner = User::factory()->withRole('planner')->create();
        $this->assertSame(['werkorders.inzien', 'werkorders.bewerken', 'werkorders.volledig', 'planning.inzien', 'planning.bewerken', 'planning.volledig', 'nieuws.inzien', 'gegevens.artikelprijzen', 'gegevens.projectbedragen', 'gegevens.klantcontact'], $planner->rights());
        $this->assertTrue($planner->hasRight('planning.bewerken'));
        $this->assertFalse($planner->hasRight('beheer'));

        $this->assertSame([], User::factory()->create()->rights());
        $this->assertSame([], User::factory()->withRole('beheerder')->disabled()->create()->rights());
    }
}
