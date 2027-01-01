<?php

namespace Tests\Feature\Domains\AiConnector;

use App\Domains\AiConnector\ClientIds;
use App\Domains\AiConnector\Grants;
use App\Domains\AiConnector\OAuthGrant;
use App\Domains\Audit\AuditEntry;
use App\Domains\Push\PushSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Tests\TestCase;

/**
 * The OAuth 2.1 server of the AI connection: metadata, registration, authorize, consent, token and revoke.
 */
final class OAuthServerTest extends TestCase
{
    use ConnectorTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectorOn();
    }

    public function test_metadata_names_the_addresses_of_the_old_application(): void
    {
        $this->getJson('/api/oauth/authorization-server')->assertOk()
            ->assertJsonPath('issuer', 'http://localhost')
            ->assertJsonPath('authorization_endpoint', 'http://localhost/app/oauth/authorize')
            ->assertJsonPath('token_endpoint', 'http://localhost/app/oauth/token')
            ->assertJsonPath('registration_endpoint', 'http://localhost/app/oauth/register')
            ->assertJsonPath('code_challenge_methods_supported', ['S256']);
        $this->getJson('/api/oauth/protected-resource')->assertOk()
            ->assertJsonPath('resource', 'http://localhost/app/mcp')
            ->assertJsonPath('authorization_servers', ['http://localhost']);
    }

    public function test_register_signs_a_client_id_for_known_apps_only(): void
    {
        $response = $this->postJson('/api/oauth/register', ['client_name' => "Claude <b>\x07", 'redirect_uris' => [self::REDIRECT, 'http://127.0.0.1:33418/callback']])
            ->assertCreated()
            ->assertJsonPath('client_name', 'Claude b')
            ->assertJsonPath('token_endpoint_auth_method', 'none');
        $client = ClientIds::verify($this->jsonString($response, 'client_id'));
        $this->assertNotNull($client);
        $this->assertSame([self::REDIRECT, 'http://127.0.0.1:33418/callback'], $client->redirectUris);

        $this->assertOAuthError($this->postJson('/api/oauth/register', ['redirect_uris' => ['https://evil.example/cb']]), 'invalid_redirect_uri');
        $this->assertOAuthError($this->postJson('/api/oauth/register', ['redirect_uris' => ['https://claude.ai:8443/cb']]), 'invalid_redirect_uri');
        $this->assertOAuthError($this->postJson('/api/oauth/register', ['redirect_uris' => ['https://user@claude.ai/cb']]), 'invalid_redirect_uri');
        $this->assertOAuthError($this->postJson('/api/oauth/register', ['redirect_uris' => [self::REDIRECT], 'grant_types' => ['client_credentials']]), 'invalid_client_metadata');
        $this->assertOAuthError($this->postJson('/api/oauth/register', []), 'invalid_client_metadata');
        $this->assertOAuthError($this->postJson('/api/oauth/register', ['redirect_uris' => array_fill(0, 4, self::REDIRECT)]), 'invalid_client_metadata');
    }

    public function test_a_changed_client_id_is_refused(): void
    {
        $clientId = $this->registerClient();
        $forged = ClientIds::sign('Claude', ['https://evil.example/cb']);
        $tampered = substr($clientId, 0, -2).(str_ends_with($clientId, 'AA') ? 'BB' : 'AA');

        $this->assertNull(ClientIds::verify($tampered));
        $this->assertNull(ClientIds::verify('aqtc_onzin'));
        $this->assertNotNull(ClientIds::verify($forged));
        // A forged id only gets through with the application key, and even then the return address is checked.
        $this->authorize($forged, ['redirect_uri' => 'https://evil.example/cb'])->assertRedirect('http://localhost/app/koppelen?fout=terugkeeradres');
    }

    public function test_authorize_sends_untrusted_errors_to_the_consent_screen(): void
    {
        $client = $this->registerClient();

        $this->authorize('aqtc_onbekend')->assertRedirect('http://localhost/app/koppelen?fout=onbekende_app');
        $this->authorize($client, ['redirect_uri' => 'https://claude.ai/anders'])->assertRedirect('http://localhost/app/koppelen?fout=terugkeeradres');
        $this->get('/api/oauth/authorize?client_id[]=x')->assertRedirect('http://localhost/app/koppelen?fout=ongeldig');
    }

    public function test_authorize_sends_trusted_errors_back_to_the_app_with_state_and_issuer(): void
    {
        $client = $this->registerClient();
        $cases = [
            'unsupported_response_type' => ['response_type' => 'token'],
            'invalid_request' => ['code_challenge_method' => 'plain'],
            'invalid_scope' => ['scope' => 'offertes.concept alles'],
            'invalid_target' => ['resource' => 'https://elders.example/mcp'],
        ];
        foreach ($cases as $error => $overrides) {
            $location = (string) $this->authorize($client, $overrides)->assertRedirect()->headers->get('Location');
            $this->assertStringStartsWith(self::REDIRECT.'?', $location);
            $params = $this->paramsOf($location);
            $this->assertSame($error, $params['error']);
            $this->assertSame('staat-123', $params['state']);
            $this->assertSame('http://localhost', $params['iss']);
        }
        $location = (string) $this->authorize($client, ['code_challenge' => 'te-kort'])->headers->get('Location');
        $this->assertSame('invalid_request', $this->paramsOf($location)['error']);
    }

    public function test_consent_screen_requires_sign_in_switch_and_a_staff_account(): void
    {
        $id = $this->pendingId($this->authorize($this->registerClient()));

        $this->getJson("/api/ai-connector/requests/{$id}")->assertUnauthorized();
        $this->postJson("/api/ai-connector/requests/{$id}", ['decision' => 'allow'])->assertUnauthorized();

        // A customer never reaches the app API at all (TAK-0170).
        $this->actingAs(User::factory()->withRole('klant')->create());
        $this->getJson("/api/ai-connector/requests/{$id}")->assertForbidden()->assertJsonPath('code', 'customer_account');

        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson("/api/ai-connector/requests/{$id}")->assertForbidden()->assertJsonPath('code', 'no_scopes');

        $this->connectorOn(false);
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson("/api/ai-connector/requests/{$id}")->assertForbidden()->assertJsonPath('code', 'connector_off');
        $this->postJson("/api/ai-connector/requests/{$id}", ['decision' => 'allow'])->assertForbidden();
    }

    public function test_consent_screen_shows_only_the_scopes_the_role_allows(): void
    {
        $id = $this->pendingId($this->authorize($this->registerClient(), ['scope' => 'facturen.lezen werkorders.concept artikelen.lezen']));
        $planner = User::factory()->withRole('planner')->create(['name' => 'Piet Planner']);

        $this->actingAs($planner)->getJson("/api/ai-connector/requests/{$id}")->assertOk()
            ->assertJsonPath('data.app', 'Claude')
            ->assertJsonPath('data.host', 'claude.ai')
            ->assertJsonPath('data.account', 'Piet Planner')
            ->assertJsonPath('data.scopes.*.key', ['artikelen.lezen', 'werkorders.concept']);

        // The first user who opens the request claims it.
        $this->actingAs(User::factory()->withRole('installateur')->create())
            ->getJson("/api/ai-connector/requests/{$id}")->assertNotFound();
        $this->getJson('/api/ai-connector/requests/'.str_repeat('a', 32))->assertNotFound();
    }

    public function test_decision_is_validated_and_deny_goes_back_with_access_denied(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $id = $this->pendingId($this->authorize($this->registerClient()));
        $this->actingAs($user);

        $this->postJson("/api/ai-connector/requests/{$id}", [])->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->postJson("/api/ai-connector/requests/{$id}", ['decision' => 'misschien'])->assertUnprocessable();

        $redirect = $this->jsonString($this->postJson("/api/ai-connector/requests/{$id}", ['decision' => 'deny'])->assertOk(), 'redirect');
        $this->assertSame('access_denied', $this->paramsOf($redirect)['error']);
        $this->assertSame('staat-123', $this->paramsOf($redirect)['state']);
        $this->assertSame(0, OAuthGrant::query()->count());
        $this->assertTrue(AuditEntry::query()->where('event', 'ai_connector.denied')->where('context->app', 'claude.ai')->exists());
        $this->postJson("/api/ai-connector/requests/{$id}", ['decision' => 'allow'])->assertNotFound();
    }

    public function test_allow_records_a_consent_with_hashes_only_and_writes_the_audit_log(): void
    {
        $user = User::factory()->withRole('planner')->create();

        $consent = $this->consent($user);

        $grant = OAuthGrant::query()->sole();
        $this->assertSame($user->id, $grant->user_id);
        $this->assertSame(hash('sha256', $consent['code']), $grant->code_hash);
        $this->assertStringStartsWith("aqt_ac_{$grant->tenant_id}.", $consent['code']);
        $this->assertNotContains('facturen.lezen', $grant->scopes);
        $this->assertContains('werkorders.concept', $grant->scopes);
        $entry = AuditEntry::query()->where('event', 'ai_connector.allowed')->sole();
        $this->assertStringNotContainsString($consent['code'], (string) json_encode($entry->getAttribute('context')));
    }

    public function test_code_exchange_gives_tokens_once(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $consent = $this->consent($user);

        $response = $this->exchange($consent['client'], $consent['code'])->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 3600);
        $this->assertStringStartsWith('aqt_at_', $this->jsonString($response, 'access_token'));
        $this->assertStringStartsWith('aqt_rt_', $this->jsonString($response, 'refresh_token'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        // The same code again: someone else has it too, so the whole consent ends.
        $this->assertOAuthError($this->exchange($consent['client'], $consent['code']), 'invalid_grant');
        $this->assertNotNull(OAuthGrant::query()->sole()->revoked_at);
    }

    public function test_code_exchange_checks_pkce_client_redirect_and_expiry(): void
    {
        $user = User::factory()->withRole('installateur')->create();

        $consent = $this->consent($user);
        $this->assertOAuthError($this->exchange($consent['client'], $consent['code'], ['code_verifier' => str_repeat('x', 43)]), 'invalid_grant');
        $this->assertOAuthError($this->exchange($consent['client'], $consent['code'], ['redirect_uri' => 'https://claude.ai/anders']), 'invalid_grant');
        $this->assertOAuthError($this->exchange($this->registerClient(), $consent['code']), 'invalid_grant');
        $this->assertOAuthError($this->exchange($consent['client'], $consent['code'], ['resource' => 'https://elders.example/mcp']), 'invalid_target');
        $this->assertOAuthError($this->exchange('aqtc_onbekend', $consent['code']), 'invalid_client', 401);
        $this->assertOAuthError($this->exchange($consent['client'], $consent['code'], ['grant_type' => 'password']), 'unsupported_grant_type');
        $this->assertOAuthError($this->post('/api/oauth/token', ['client_id' => $consent['client']]), 'invalid_request');
        $this->exchange($consent['client'], $consent['code'], ['resource' => 'http://localhost/app/mcp/'])->assertOk();

        $late = $this->consent($user);
        $this->travel(6)->minutes();
        $this->assertOAuthError($this->exchange($late['client'], $late['code']), 'invalid_grant');
    }

    public function test_refresh_rotates_and_a_reused_refresh_token_ends_the_consent(): void
    {
        $tokens = $this->tokensFor(User::factory()->withRole('installateur')->create());
        $refresh = fn (string $token) => $this->post('/api/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $tokens['client'], 'refresh_token' => $token]);

        $second = $this->jsonString($refresh($tokens['refresh'])->assertOk(), 'refresh_token');
        $this->assertNotSame($tokens['refresh'], $second);
        // Within the grace period (parallel request, retry) the old token only gets invalid_grant.
        $this->assertOAuthError($refresh($tokens['refresh']), 'invalid_grant');
        $third = $this->jsonString($refresh($second)->assertOk(), 'refresh_token');
        $this->assertNull(OAuthGrant::query()->sole()->revoked_at);

        $this->travel(2)->minutes();
        $this->assertOAuthError($refresh($second), 'invalid_grant');
        $this->assertNotNull(OAuthGrant::query()->sole()->revoked_at);
        $this->assertOAuthError($refresh($third), 'invalid_grant');
    }

    public function test_tokens_stop_when_the_account_may_no_longer_connect(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $tokens = $this->tokensFor($user);
        $user->forceFill(['password' => 'een-heel-nieuw-wachtwoord'])->save();

        $this->assertOAuthError($this->post('/api/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $tokens['client'], 'refresh_token' => $tokens['refresh']]), 'invalid_grant');
        $this->assertNotNull(OAuthGrant::query()->sole()->revoked_at);
    }

    /** Melding: TAK-0653: the consent was given with the password alone. */
    public function test_setting_up_2fa_ends_the_consents_and_the_phones(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $other = $this->tokensFor(User::factory()->withRole('installateur')->create());
        $this->app['auth']->forgetGuards();
        $tokens = $this->tokensFor($user);
        (new PushSubscription)->forceFill(['user_id' => $user->id, 'endpoint' => 'x', 'endpoint_hash' => str_repeat('a', 64), 'p256dh' => 'x', 'auth' => 'x', 'label' => 'Android'])->save();

        event(new TwoFactorAuthenticationConfirmed($user));

        $this->assertNull(app(Grants::class)->findAccess($tokens['access']));
        $this->assertOAuthError($this->post('/api/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $tokens['client'], 'refresh_token' => $tokens['refresh']]), 'invalid_grant');
        $this->assertNotNull(app(Grants::class)->findAccess($other['access']));
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_switched_off_connection_gives_no_tokens_but_keeps_the_consent(): void
    {
        $tokens = $this->tokensFor(User::factory()->withRole('installateur')->create());
        $this->connectorOn(false);

        $this->assertOAuthError($this->post('/api/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $tokens['client'], 'refresh_token' => $tokens['refresh']]), 'invalid_grant');
        $this->connectorOn();
        $this->post('/api/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $tokens['client'], 'refresh_token' => $tokens['refresh']])->assertOk();
    }

    public function test_revoke_endpoint_ends_the_consent_of_its_own_app_only(): void
    {
        $tokens = $this->tokensFor(User::factory()->withRole('installateur')->create());

        $this->post('/api/oauth/revoke', ['client_id' => $this->registerClient(), 'token' => $tokens['refresh']])->assertOk();
        $this->assertNull(OAuthGrant::query()->sole()->revoked_at);
        $this->post('/api/oauth/revoke', ['client_id' => $tokens['client'], 'token' => 'onbekend'])->assertOk();
        $this->assertOAuthError($this->post('/api/oauth/revoke', ['client_id' => 'aqtc_x', 'token' => $tokens['refresh']]), 'invalid_client', 401);

        $this->post('/api/oauth/revoke', ['client_id' => $tokens['client'], 'token' => $tokens['access']])->assertOk();
        $this->assertNotNull(OAuthGrant::query()->sole()->revoked_at);
    }
}
