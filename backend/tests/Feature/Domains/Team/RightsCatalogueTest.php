<?php

namespace Tests\Feature\Domains\Team;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RightsCatalogueTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/team/rights')->assertUnauthorized();
    }

    public function test_user_without_beheer_gets_403_in_dutch(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create())
            ->getJson('/api/team/rights')
            ->assertForbidden()
            ->assertExactJson(['message' => 'Je hebt geen rechten voor deze actie.', 'code' => 'forbidden']);
    }

    public function test_user_without_a_role_gets_403(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/team/rights')->assertForbidden();
    }

    public function test_beheerder_without_2fa_gets_the_2fa_answer(): void
    {
        $this->actingAs(User::factory()->withRole('beheerder')->create())
            ->getJson('/api/team/rights')
            ->assertForbidden()
            ->assertJsonPath('code', 'two_factor_required');
    }

    public function test_beheerder_gets_the_catalogue(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())
            ->getJson('/api/team/rights')
            ->assertOk()
            ->assertJsonCount(17, 'data')
            ->assertJsonPath('kinds', ['medewerker' => 'Medewerker', 'klant' => 'Klant'])
            ->assertJsonPath('data.0', [
                'key' => 'plannen',
                'label' => 'Beregeningsplanner',
                'description' => 'Plannen tekenen en de eigen plannen inzien.',
                'kinds' => ['medewerker', 'klant'],
                'locked' => false,
                'needs' => [],
            ]);

        $response->assertJsonPath('data.16.key', 'beheer')->assertJsonPath('data.16.locked', true);
        $response->assertJsonPath('data.7.needs', ['werkorders']);
    }
}
