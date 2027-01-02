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

    public function test_a_fitter_and_a_picker_pass_without_2fa(): void
    {
        foreach (['installateur', 'picker'] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create());
            $this->getJson('/api/test-feature')->assertOk();
            $this->getJson('/api/me')->assertOk()->assertJsonPath('two_factor_enabled', false)->assertJsonPath('two_factor_missing', false);
        }
    }

    /** ADR 0198: one right on customers, quotes, sales orders or invoices is enough. */
    public function test_office_staff_without_2fa_are_refused_by_the_server(): void
    {
        foreach (['klanten.inzien', 'offertes.inzien', 'verkooporders.inzien', 'facturen.inzien'] as $right) {
            $this->actingAs(User::factory()->withRights($right)->withoutTwoFactor()->create());
            $this->getJson('/api/test-feature')->assertForbidden()->assertJsonPath('code', 'two_factor_required');
            $this->getJson('/api/me')->assertOk()->assertJsonPath('two_factor_missing', true);

            $this->actingAs(User::factory()->withRights($right)->create());
            $this->getJson('/api/test-feature')->assertOk();
        }
    }

    public function test_a_right_given_to_one_person_counts_too(): void
    {
        $picker = User::factory()->withRole('picker')->withRightChanges(['facturen.inzien'])->create();
        $this->actingAs($picker)->getJson('/api/test-feature')->assertForbidden()->assertJsonPath('code', 'two_factor_required');

        $less = User::factory()->withRights('klanten.inzien', 'artikelen.inzien')->withoutTwoFactor()->withRightChanges([], ['klanten.inzien'])->create();
        $this->actingAs($less)->getJson('/api/test-feature')->assertOk();
    }

    public function test_me_and_2fa_setup_stay_reachable_without_2fa(): void
    {
        $this->actingAs(User::factory()->withRole('beheerder')->create())->withSession(['auth.password_confirmed_at' => time()]);

        $this->getJson('/api/me')->assertOk()->assertJsonPath('two_factor_enabled', false)->assertJsonPath('two_factor_missing', true);
        $this->postJson('/api/auth/user/two-factor-authentication')->assertOk();
    }

    public function test_guest_still_gets_401(): void
    {
        $this->getJson('/api/test-feature')->assertUnauthorized();
    }
}
