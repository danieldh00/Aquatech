<?php

namespace Tests\Feature\Domains\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_signed_in_user_gets_only_public_fields(): void
    {
        $user = User::factory()->create(['name' => 'Eigenaar', 'email' => 'eigenaar@example.com']);

        $this->actingAs($user)
            ->getJson('/api/me')
            ->assertOk()
            ->assertExactJson([
                'id' => $user->id,
                'name' => 'Eigenaar',
                'email' => 'eigenaar@example.com',
                'two_factor_enabled' => false,
            ]);
    }

    public function test_two_factor_enabled_is_true_after_confirmation(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create())
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('two_factor_enabled', true);
    }
}
