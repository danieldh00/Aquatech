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

    public function test_user_rights_follow_the_role_and_its_needs(): void
    {
        $planner = User::factory()->withRole('planner')->create();
        $this->assertSame(['werkorders', 'planning'], $planner->rights());
        $this->assertTrue($planner->hasRight('planning'));
        $this->assertFalse($planner->hasRight('beheer'));

        $this->assertSame([], User::factory()->create()->rights());
        $this->assertSame([], User::factory()->withRole('beheerder')->disabled()->create()->rights());
    }
}
