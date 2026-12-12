<?php

namespace Tests\Feature\Domains\AiConnector;

use App\Domains\AiConnector\ConnectorGrant;
use App\Domains\AiConnector\Http\AuthenticateConnectorToken;
use App\Domains\AiConnector\OAuthGrant;
use App\Domains\Team\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The Bearer middleware for the MCP endpoint, on a route that only exists in this test (the endpoint itself comes
 * later, per domain). Every request checks the user again, like userForGrant in the old application.
 */
final class ConnectorTokenTest extends TestCase
{
    use ConnectorTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectorOn();

        $answer = static function (Request $request): JsonResponse {
            $grant = $request->attributes->get(ConnectorGrant::ATTRIBUTE);

            return new JsonResponse(['user' => $request->user()?->getAuthIdentifier(), 'grant' => $grant instanceof ConnectorGrant ? $grant->id : null]);
        };
        Route::middleware(AuthenticateConnectorToken::class)->get('/api/test-mcp', $answer);
        Route::middleware(AuthenticateConnectorToken::class.':facturen.lezen')->get('/api/test-mcp/facturen', $answer);
        Route::middleware(AuthenticateConnectorToken::class.':werkorders.concept')->get('/api/test-mcp/werkorders', $answer);
    }

    public function test_without_a_valid_token_the_answer_is_401_with_the_resource_metadata(): void
    {
        $response = $this->getJson('/api/test-mcp')->assertUnauthorized()->assertJsonPath('error', 'invalid_token');
        $this->assertStringContainsString('resource_metadata="http://localhost/.well-known/oauth-protected-resource/app/mcp"', (string) $response->headers->get('WWW-Authenticate'));

        $this->getJson('/api/test-mcp', ['Authorization' => 'Bearer onzin'])->assertUnauthorized();
        $this->getJson('/api/test-mcp', ['Authorization' => 'Bearer aqt_at_x.'.str_repeat('a', 43)])->assertUnauthorized();
    }

    public function test_a_valid_token_acts_as_the_user_and_records_the_last_use(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $tokens = $this->tokensFor($user);
        OAuthGrant::query()->update(['last_used_at' => now()->subHour()]);

        $this->getJson('/api/test-mcp', ['Authorization' => "Bearer {$tokens['access']}"])->assertOk()
            ->assertJsonPath('user', $user->id)
            ->assertJsonPath('grant', OAuthGrant::query()->sole()->id);
        $this->assertTrue(OAuthGrant::query()->sole()->last_used_at?->isAfter(now()->subMinute()));
    }

    public function test_scope_must_be_granted_and_still_allowed_by_the_role(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $tokens = $this->tokensFor($user);
        $header = ['Authorization' => "Bearer {$tokens['access']}"];

        // Installateur has no right facturen, so the consent never held facturen.lezen.
        $this->getJson('/api/test-mcp/facturen', $header)->assertForbidden()->assertJsonPath('error', 'insufficient_scope');
        $this->getJson('/api/test-mcp/werkorders', $header)->assertOk();

        // The role loses the right afterwards: the scope stops working at once.
        Role::query()->where('key', 'installateur')->update(['rights' => json_encode(['plannen', 'offertes'])]);
        $this->getJson('/api/test-mcp/werkorders', $header)->assertForbidden();
        $this->getJson('/api/test-mcp', $header)->assertOk();
    }

    public function test_expired_and_revoked_tokens_are_refused(): void
    {
        $tokens = $this->tokensFor(User::factory()->withRole('installateur')->create());
        $header = ['Authorization' => "Bearer {$tokens['access']}"];

        $this->travel(61)->minutes();
        $this->getJson('/api/test-mcp', $header)->assertUnauthorized();
        $this->travelBack();

        OAuthGrant::query()->update(['revoked_at' => now()]);
        $this->getJson('/api/test-mcp', $header)->assertUnauthorized();
    }

    public function test_user_is_checked_again_on_every_request(): void
    {
        $cases = [
            'uitgeschakeld' => fn (User $user) => $user->forceFill(['disabled_at' => now()])->save(),
            'nieuw wachtwoord' => fn (User $user) => $user->forceFill(['password' => 'een-heel-nieuw-wachtwoord'])->save(),
            'uitnodiging open' => fn (User $user) => $user->forceFill(['must_change_password' => true])->save(),
            'nu klant' => fn (User $user) => $user->forceFill(['role_id' => Role::query()->where('key', 'klant')->value('id')])->save(),
            'beheer zonder 2FA' => fn (User $user) => $user->forceFill(['role_id' => Role::query()->where('key', 'beheerder')->value('id'), 'two_factor_confirmed_at' => null])->save(),
        ];
        foreach ($cases as $case => $change) {
            $user = User::factory()->withRole('installateur')->create();
            $header = ['Authorization' => 'Bearer '.$this->tokensFor($user)['access']];
            $this->getJson('/api/test-mcp', $header)->assertOk();

            $change($user);

            $this->assertSame(401, $this->getJson('/api/test-mcp', $header)->status(), $case);
        }
    }

    public function test_switched_off_connection_refuses_tokens(): void
    {
        $header = ['Authorization' => 'Bearer '.$this->tokensFor(User::factory()->withRole('installateur')->create())['access']];

        $this->connectorOn(false);

        $this->getJson('/api/test-mcp', $header)->assertUnauthorized();
    }
}
