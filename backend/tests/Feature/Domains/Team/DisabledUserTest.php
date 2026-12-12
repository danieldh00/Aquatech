<?php

namespace Tests\Feature\Domains\Team;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A disabled account loses access, also with a session that was still open.
 */
final class DisabledUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_open_session_of_a_disabled_user_gets_401(): void
    {
        $user = User::factory()->withRole('installateur')->disabled()->create();

        $this->actingAs($user)
            ->getJson('/api/me')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Dit account is uitgeschakeld.', 'code' => 'account_disabled']);
    }

    public function test_a_disabled_beheerder_cannot_reach_the_team_routes(): void
    {
        $user = User::factory()->admin()->disabled()->create();

        $this->actingAs($user)->getJson('/api/team/users')->assertUnauthorized();
    }

    public function test_an_enabled_user_keeps_access(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create())->getJson('/api/me')->assertOk();
    }
}
