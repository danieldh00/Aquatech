<?php

namespace Tests\Feature\Domains\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class RequireConfirmedTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // A route like every future feature route: api group + auth:sanctum, no extra middleware.
        Route::middleware(['api', 'auth:sanctum'])->get('/api/test-feature', fn () => ['ok' => true]);
    }

    public function test_beheerder_without_confirmed_2fa_gets_403_with_code(): void
    {
        $this->actingAs(User::factory()->withRole('beheerder')->create())
            ->getJson('/api/test-feature')
            ->assertForbidden()
            ->assertExactJson([
                'message' => 'Tweestapsverificatie is verplicht. Stel die eerst in.',
                'code' => 'two_factor_required',
            ]);
    }

    public function test_beheerder_with_confirmed_2fa_passes(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->getJson('/api/test-feature')
            ->assertOk();
    }

    public function test_staff_without_the_right_beheer_passes_without_2fa(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create())
            ->getJson('/api/test-feature')
            ->assertOk();
    }

    public function test_an_own_role_never_has_beheer_so_2fa_is_not_mandatory(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->create())
            ->getJson('/api/test-feature')
            ->assertOk();
    }

    public function test_me_and_2fa_setup_stay_reachable_without_2fa(): void
    {
        $this->actingAs(User::factory()->withRole('beheerder')->create())->withSession(['auth.password_confirmed_at' => time()]);

        $this->getJson('/api/me')->assertOk()->assertJsonPath('two_factor_enabled', false);
        $this->postJson('/api/auth/user/two-factor-authentication')->assertOk();
    }

    public function test_guest_still_gets_401(): void
    {
        $this->getJson('/api/test-feature')->assertUnauthorized();
    }
}
