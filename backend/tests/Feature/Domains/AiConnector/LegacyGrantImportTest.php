<?php

namespace Tests\Feature\Domains\AiConnector;

use App\Domains\AiConnector\OAuthGrant;
use App\Domains\AiConnector\Tokens;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * ai-koppeling:import-oud (ADR 0065): a connected AI app of the old application keeps working after the switch-over.
 * The old schema is faked in the same transaction as the test.
 */
final class LegacyGrantImportTest extends TestCase
{
    use ConnectorTestHelpers, RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string OLD_USER = '0193a1c2-7d4e-7f00-8a00-00000000a001';

    private const string GRANT = '0193a1c2-7d4e-7f00-8a00-00000000b001';

    /** A client_id of the old application: right form, signed with a key this stack does not know. */
    private string $client;

    private string $refresh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectorOn();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA oude_app_test;
            CREATE TABLE oude_app_test.tenants (id uuid PRIMARY KEY, slug text, environment text, parent_id uuid, created_at timestamptz);
            CREATE TABLE oude_app_test.users (id uuid PRIMARY KEY, tenant_id uuid, email text);
            CREATE TABLE oude_app_test.oauth_grants (
                id uuid PRIMARY KEY, tenant_id uuid, user_id uuid, client_id_hash text, client_name text, redirect_uri text, scope text,
                resource text, fingerprint text, code_hash text, code_challenge text, code_expires_at text, code_used_at text,
                access_hash text, access_expires_at text, refresh_hash text, refresh_expires_at text, previous_refresh_hash text,
                rotated_at text, created_at text, last_used_at text, revoked_at text, expires_at text
            );
            SQL);
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        DB::table('oude_app_test.users')->insert(['id' => self::OLD_USER, 'tenant_id' => self::OLD_TENANT, 'email' => 'Eigenaar@Example.com']);

        $payload = Tokens::base64url((string) json_encode(['n' => 'Claude', 'r' => [self::REDIRECT], 't' => 1765000000, 'i' => 'oud'], JSON_UNESCAPED_SLASHES));
        $this->client = "aqtc_{$payload}.".str_repeat('x', 43);
        $this->refresh = 'aqt_rt_'.self::OLD_TENANT.'.'.str_repeat('r', 43);
        DB::table('oude_app_test.oauth_grants')->insert([
            'id' => self::GRANT, 'tenant_id' => self::OLD_TENANT, 'user_id' => self::OLD_USER, 'client_id_hash' => hash('sha256', $this->client),
            'client_name' => 'Claude', 'redirect_uri' => self::REDIRECT, 'scope' => 'klanten.lezen artikelen.lezen', 'resource' => 'http://localhost/app/mcp',
            'fingerprint' => 'oude-vingerafdruk', 'code_hash' => hash('sha256', 'oude-code'), 'code_challenge' => self::challenge(),
            'code_used_at' => '2026-12-01T10:00:00.000Z', 'access_hash' => hash('sha256', 'aqt_at_'.self::OLD_TENANT.'.'.str_repeat('a', 43)),
            'access_expires_at' => now()->addHour()->toIso8601String(), 'refresh_hash' => Tokens::hash($this->refresh),
            'refresh_expires_at' => now()->addDays(20)->toIso8601String(), 'created_at' => '2026-12-01T10:00:00.000Z',
            'expires_at' => now()->addDays(80)->toIso8601String(),
        ]);
        // A revoked consent never comes along.
        DB::table('oude_app_test.oauth_grants')->insert([
            'id' => '0193a1c2-7d4e-7f00-8a00-00000000b002', 'tenant_id' => self::OLD_TENANT, 'user_id' => self::OLD_USER, 'client_id_hash' => 'x',
            'redirect_uri' => self::REDIRECT, 'refresh_hash' => 'y', 'refresh_expires_at' => now()->addDay()->toIso8601String(),
            'created_at' => '2026-12-01T10:00:00.000Z', 'revoked_at' => '2026-12-02T10:00:00.000Z', 'expires_at' => now()->addDays(80)->toIso8601String(),
        ]);
    }

    public function test_waits_for_the_user_and_imports_once_the_user_is_there(): void
    {
        $this->assertSame(0, Artisan::call('ai-koppeling:import-oud', ['--auto' => true]));
        $this->assertSame(0, OAuthGrant::query()->count());
        $this->assertFalse((new Settings)->isStored('aiConnectorImport'));

        User::factory()->withRole('installateur')->create(['email' => 'eigenaar@example.com']);
        $this->assertSame(0, Artisan::call('ai-koppeling:import-oud', ['--auto' => true]));
        $grant = OAuthGrant::query()->sole();
        $this->assertSame(self::GRANT, $grant->id);
        $this->assertSame('', $grant->fingerprint);
        $this->assertNotNull($grant->imported_at);
        $this->assertTrue((new Settings)->isStored('aiConnectorImport'));

        // Done: a next start does nothing, and by hand it skips what is there.
        $this->assertSame(0, Artisan::call('ai-koppeling:import-oud'));
        $this->assertSame(1, OAuthGrant::query()->count());
    }

    public function test_dry_run_stores_nothing(): void
    {
        User::factory()->withRole('installateur')->create(['email' => 'eigenaar@example.com']);
        $command = $this->artisan('ai-koppeling:import-oud', ['--dry-run' => true]);
        assert($command instanceof PendingCommand);
        $command->assertSuccessful()->expectsOutputToContain('Proefrun')->run();
        $this->assertSame(0, OAuthGrant::query()->count());
    }

    public function test_the_old_tokens_keep_working_and_bind_to_the_current_password(): void
    {
        $user = User::factory()->withRole('installateur')->create(['email' => 'eigenaar@example.com']);
        Artisan::call('ai-koppeling:import-oud', ['--auto' => true]);

        // The access token of the old app works at once and binds the consent to the password of now.
        $old = 'aqt_at_'.self::OLD_TENANT.'.'.str_repeat('a', 43);
        $this->withToken($old)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertOk();
        $this->assertNotSame('', OAuthGrant::query()->sole()->fingerprint);

        // Refresh with the old (unsigned) client id: new tokens of this stack.
        $response = $this->post('/api/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $this->client, 'refresh_token' => $this->refresh])->assertOk();
        $access = $this->jsonString($response, 'access_token');
        $this->assertStringStartsWith('aqt_at_', $access);
        $this->app['auth']->forgetGuards();
        $this->withToken($access)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertOk();

        // A new password ends the consent, like any other.
        $user->forceFill(['password' => 'Een-Ander-Wachtwoord-2026!'])->save();
        $this->app['auth']->forgetGuards();
        $this->withToken($access)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
    }

    public function test_a_user_whose_invitation_is_open_is_refused_and_the_consent_waits_for_the_own_password(): void
    {
        $user = User::factory()->withRole('installateur')->create(['email' => 'eigenaar@example.com', 'must_change_password' => true]);
        Artisan::call('ai-koppeling:import-oud', ['--auto' => true]);
        $old = 'aqt_at_'.self::OLD_TENANT.'.'.str_repeat('a', 43);

        $this->withToken($old)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
        $this->assertSame('', OAuthGrant::query()->sole()->fingerprint);
        $this->assertNull(OAuthGrant::query()->sole()->revoked_at);

        // The user sets the own password: the consent works and binds to that password.
        $user->forceFill(['password' => 'Eigen-Wachtwoord-2026!', 'must_change_password' => false])->save();
        $this->app['auth']->forgetGuards();
        $this->withToken($old)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertOk();
        $this->assertNotSame('', OAuthGrant::query()->sole()->fingerprint);
    }

    public function test_an_unsigned_client_id_never_works_for_a_consent_made_here(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $tokens = $this->tokensFor($user);
        $forged = 'aqtc_'.explode('.', substr($tokens['client'], 5))[0].'.'.str_repeat('z', 43);
        // Even when the hash would match, an unsigned client id only counts for a consent taken over from the old app.
        OAuthGrant::query()->update(['client_id_hash' => hash('sha256', $forged)]);

        $this->post('/api/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $forged, 'refresh_token' => $tokens['refresh']])
            ->assertStatus(400);
    }
}
