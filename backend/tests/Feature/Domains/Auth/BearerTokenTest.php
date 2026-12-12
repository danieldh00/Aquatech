<?php

namespace Tests\Feature\Domains\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The SPA uses the session cookie only: an `Authorization: Bearer` header is ignored by auth:sanctum, never a 500
 * (there are no Sanctum API tokens).
 */
final class BearerTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_bearer_token_without_a_session_is_unauthenticated(): void
    {
        $this->getJson('/api/me', ['Authorization' => 'Bearer 1|willekeurig-token'])->assertUnauthorized();
        $this->getJson('/api/me', ['Authorization' => 'Bearer onzin'])->assertUnauthorized();
    }

    public function test_a_bearer_header_does_not_disturb_a_signed_in_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/me', ['Authorization' => 'Bearer onzin'])->assertOk()->assertJsonPath('id', $user->id);
    }
}
