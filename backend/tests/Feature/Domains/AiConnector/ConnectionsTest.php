<?php

namespace Tests\Feature\Domains\AiConnector;

use App\Domains\AiConnector\OAuthGrant;
use App\Domains\Audit\AuditEntry;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The screen AI-koppeling: own connections, all connections for the right beheer, and revoking.
 */
final class ConnectionsTest extends TestCase
{
    use ConnectorTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectorOn();
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/ai-connector/connections')->assertUnauthorized();
        $this->deleteJson('/api/ai-connector/connections/'.Str::uuid7())->assertUnauthorized();
    }

    public function test_list_shows_own_active_connections_without_secrets(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $this->tokensFor($user);
        $this->tokensFor(User::factory()->withRole('planner')->create());
        // A code that was never exchanged is not a connection yet.
        $this->consent($user);

        $response = $this->actingAs($user)->getJson('/api/ai-connector/connections')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.app', 'Claude')
            ->assertJsonPath('data.0.host', 'claude.ai')
            ->assertJsonPath('available', true)
            ->assertJsonPath('url', 'http://localhost/app/mcp')
            ->assertJsonPath('can_manage_all', false);
        $this->assertSame(['id', 'app', 'host', 'scopes', 'created_at', 'last_used_at', 'valid_until'], array_keys((array) $response->json('data.0')));

        $this->getJson('/api/ai-connector/connections?all=1')->assertForbidden();
        $this->getJson('/api/ai-connector/connections?all=ja')->assertUnprocessable()->assertJsonValidationErrors('all');
    }

    public function test_available_is_false_when_switched_off_or_for_a_role_without_scopes(): void
    {
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create())
            ->getJson('/api/ai-connector/connections')->assertOk()->assertJsonPath('available', false);

        $this->connectorOn(false);
        $this->actingAs(User::factory()->withRole('installateur')->create())
            ->getJson('/api/ai-connector/connections')->assertOk()->assertJsonPath('available', false);
    }

    public function test_admin_sees_and_revokes_all_connections(): void
    {
        $owner = User::factory()->withRole('installateur')->create(['name' => 'Ina Installateur']);
        $this->tokensFor($owner);
        $grant = OAuthGrant::query()->sole();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->getJson('/api/ai-connector/connections?all=1')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user.name', 'Ina Installateur')
            ->assertJsonPath('can_manage_all', true);

        $this->deleteJson("/api/ai-connector/connections/{$grant->id}")->assertNoContent();
        $this->assertNotNull($grant->fresh()?->revoked_at);
        $this->assertTrue(AuditEntry::query()->where('event', 'ai_connector.revoked')->where('user_id', $admin->id)
            ->where('context->owner', $owner->id)->exists());
        $this->deleteJson("/api/ai-connector/connections/{$grant->id}")->assertNotFound();
    }

    public function test_user_revokes_own_connection_even_when_switched_off_but_not_that_of_another(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $other = User::factory()->withRole('installateur')->create();
        $this->tokensFor($user);
        $this->tokensFor($other);
        $own = OAuthGrant::query()->where('user_id', $user->id)->sole();
        $foreign = OAuthGrant::query()->where('user_id', $other->id)->sole();
        $this->connectorOn(false);

        $this->actingAs($user)->deleteJson("/api/ai-connector/connections/{$foreign->id}")->assertNotFound();
        $this->deleteJson('/api/ai-connector/connections/'.Str::uuid7())->assertNotFound();
        $this->deleteJson("/api/ai-connector/connections/{$own->id}")->assertNoContent();
        $this->assertNull($foreign->fresh()?->revoked_at);
    }

    public function test_connection_of_another_organisation_gives_404(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $this->tokensFor($user);
        $grant = OAuthGrant::query()->sole();
        DB::table('oauth_grants')->where('id', $grant->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->actingAs(User::factory()->admin()->create())->deleteJson("/api/ai-connector/connections/{$grant->id}")->assertNotFound();
        $this->getJson('/api/ai-connector/connections?all=1')->assertOk()->assertJsonCount(0, 'data');
    }
}
