<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Audit\AuditEntry;
use App\Domains\Auth\SecurityChangeMail;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** "Inloggen met Microsoft" (ADR 0182, Melding: TAK-0574) with a simulated Microsoft. */
final class MicrosoftSignInTest extends TestCase
{
    use RefreshDatabase;

    private const string TENANT = '0193a1c2-7d4e-7f00-8a00-00000000c001';

    private const string CLIENT = '0193a1c2-7d4e-7f00-8a00-00000000c002';

    private const string OBJECT = '0193a1c2-7d4e-7f00-8a00-00000000c003';

    private const string OTHER = '0193a1c2-7d4e-7f00-8a00-00000000c009';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $settings = new Settings;
        $settings->set('microsoftLoginTenantId', strtoupper(self::TENANT));
        $settings->set('microsoftLoginClientId', self::CLIENT);
        $settings->set('microsoftLoginSecret', 'het-clientgeheim');
    }

    public function test_the_button_shows_only_when_everything_is_filled_in(): void
    {
        $this->getJson('/api/auth/microsoft')->assertOk()->assertExactJson(['enabled' => true]);
        (new Settings)->set('microsoftLoginSecret', '');
        $this->getJson('/api/auth/microsoft')->assertOk()->assertExactJson(['enabled' => false]);
        $this->browser('POST', '/api/auth/microsoft')->assertConflict()->assertJsonPath('code', 'microsoft_not_configured');
    }

    public function test_the_browser_goes_to_the_own_tenant_with_pkce_and_without_the_secret(): void
    {
        $url = $this->browser('POST', '/api/auth/microsoft', ['remember' => false, 'back' => '/offertes'])->assertOk()->json('url');
        $this->assertIsString($url);
        $this->assertStringStartsWith('https://login.microsoftonline.com/'.self::TENANT.'/oauth2/v2.0/authorize?', $url);
        $query = self::parameters($url);
        $this->assertSame([self::CLIENT, 'code', 'S256', 'openid profile'], [$query['client_id'] ?? '', $query['response_type'] ?? '', $query['code_challenge_method'] ?? '', $query['scope'] ?? '']);
        $this->assertSame(rtrim(config()->string('app.url'), '/').'/app/microsoft', $query['redirect_uri'] ?? '');
        $this->assertArrayNotHasKey('prompt', $query);
        $this->assertStringNotContainsString('het-clientgeheim', $url);

        $this->assertSame('select_account', self::parameters($this->startUrl(['choose' => true]))['prompt'] ?? '');
        $this->browser('POST', '/api/auth/microsoft', ['back' => str_repeat('a', 501)])->assertUnprocessable();
    }

    public function test_a_linked_account_signs_in_without_a_code_of_the_hub_when_microsoft_did_the_second_step(): void
    {
        $user = $this->linkedUser();
        $query = self::parameters($this->startUrl(['remember' => true, 'back' => '/offertes']));
        $this->microsoftAnswers($query, ['amr' => ['pwd', 'rsa', 'mfa']]);

        $this->complete($query)->assertOk()->assertExactJson(['status' => 'signed_in', 'back' => '/offertes']);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_log', ['event' => 'auth.microsoft_passed', 'user_id' => $user->id]);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://login.microsoftonline.com/'.self::TENANT.'/oauth2/v2.0/token'
            && $request['client_secret'] === 'het-clientgeheim' && $request['code'] === 'eenmalige-code'
            && is_string($request['code_verifier'])
            && rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '=') === ($query['code_challenge'] ?? ''));

        // The state worked once.
        $this->complete($query)->assertConflict()->assertJsonPath('code', 'microsoft_expired');
    }

    public function test_without_a_second_step_at_microsoft_the_hub_asks_its_own_code(): void
    {
        $user = $this->linkedUser();
        $query = self::parameters($this->startUrl());
        $this->microsoftAnswers($query, ['amr' => ['pwd']]);

        $this->complete($query)->assertOk()->assertJsonPath('status', 'code');
        $this->assertGuest();
        $this->browser('POST', '/api/auth/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
        $this->assertGuest();
        $this->browser('POST', '/api/auth/two-factor-challenge', ['code' => $this->otp()])->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    /** Melding: TAK-0576. Microsoft reused an open session and reported nothing about a second step. */
    public function test_with_the_second_step_left_to_microsoft_the_hub_asks_no_code(): void
    {
        $user = $this->linkedUser();
        $query = self::parameters($this->startUrl());
        $this->microsoftAnswers($query, ['amr' => null]);
        $this->complete($query)->assertOk()->assertJsonPath('status', 'code');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_log', ['event' => 'auth.microsoft_code_asked', 'user_id' => $user->id]);

        (new Settings)->set('microsoftLoginTrustMfa', true);
        $query = self::parameters($this->startUrl());
        $this->microsoftAnswers($query, ['amr' => null]);
        $this->complete($query)->assertOk()->assertJsonPath('status', 'signed_in');
        $this->assertAuthenticatedAs($user);
    }

    public function test_leaving_the_second_step_to_microsoft_lets_no_other_account_in_and_changes_nothing_for_the_password(): void
    {
        (new Settings)->set('microsoftLoginTrustMfa', true);
        $user = $this->linkedUser();
        foreach ([['acct' => 1], ['oid' => self::OTHER], ['tid' => self::OTHER]] as $claims) {
            $query = self::parameters($this->startUrl());
            $this->microsoftAnswers($query, ['amr' => null, ...$claims]);
            $this->complete($query)->assertConflict();
            $this->assertGuest();
        }
        $this->browser('POST', '/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertJsonPath('two_factor', true);
        $this->assertGuest();
    }

    public function test_only_an_administrator_leaves_the_second_step_to_microsoft_and_another_tenant_starts_without(): void
    {
        $this->putJson('/api/admin/settings', ['microsoftLoginTrustMfa' => true])->assertUnauthorized();
        $this->actingAs(User::factory()->staff()->create());
        $this->putJson('/api/admin/settings', ['microsoftLoginTrustMfa' => true])->assertUnprocessable()->assertJsonValidationErrors(['microsoftLoginTrustMfa']);

        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/settings', ['microsoftLoginTrustMfa' => true])->assertOk()->assertJsonPath('data.microsoftLoginTrustMfa.value', true);
        $this->putJson('/api/admin/settings', ['microsoftLoginTenantId' => self::TENANT])->assertOk()->assertJsonPath('data.microsoftLoginTrustMfa.value', true);
        $this->putJson('/api/admin/settings', ['microsoftLoginTenantId' => self::OTHER])->assertOk()->assertJsonPath('data.microsoftLoginTrustMfa.value', false);
        // Ticked for the new tenant in the same save.
        $this->putJson('/api/admin/settings', ['microsoftLoginTenantId' => self::TENANT, 'microsoftLoginTrustMfa' => true])->assertOk()->assertJsonPath('data.microsoftLoginTrustMfa.value', true);
        $this->assertSame([true, false, true], AuditEntry::query()->where('event', 'settings.updated')->orderBy('id')->get()->map(fn (AuditEntry $entry): mixed => $entry->context['left_to_microsoft'] ?? null)->reject(fn (mixed $value): bool => $value === null)->values()->all());
    }

    public function test_an_account_that_is_not_linked_is_refused_also_with_the_same_address(): void
    {
        $user = User::factory()->admin()->create(['email' => 'collega@voorbeeld.nl']);
        $query = self::parameters($this->startUrl());
        $this->microsoftAnswers($query, ['preferred_username' => $user->email, 'email' => $user->email]);

        $this->complete($query)->assertConflict()->assertJsonPath('code', 'microsoft_not_linked');
        $this->assertGuest();
        $this->assertNull($user->refresh()->microsoft_object_id);
        $this->assertDatabaseHas('audit_log', ['event' => 'auth.microsoft_refused']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongTokens(): iterable
    {
        yield 'other tenant' => [['tid' => self::OTHER, 'iss' => 'https://login.microsoftonline.com/'.self::OTHER.'/v2.0'], 'other_tenant'];
        yield 'other issuer' => [['iss' => 'https://login.microsoftonline.com/'.self::OTHER.'/v2.0'], 'other_tenant'];
        yield 'other app' => [['aud' => self::OTHER], 'invalid'];
        yield 'other sign-in' => [['nonce' => 'iets-anders'], 'invalid'];
        yield 'no nonce' => [['nonce' => null], 'invalid'];
        yield 'expired' => [['exp' => 1000], 'invalid'];
        yield 'no expiry' => [['exp' => null], 'invalid'];
        yield 'not valid yet' => [['nbf' => 4102444800], 'invalid'];
        yield 'no object id' => [['oid' => null], 'invalid'];
        yield 'guest by claim' => [['acct' => 1], 'guest'];
        yield 'guest by provider' => [['idp' => 'https://sts.windows.net/'.self::OTHER.'/'], 'guest'];
        yield 'personal account as guest' => [['idp' => 'live.com'], 'guest'];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    #[DataProvider('wrongTokens')]
    public function test_a_token_that_is_not_for_this_sign_in_is_refused(array $claims, string $reason): void
    {
        $this->linkedUser();
        $query = self::parameters($this->startUrl());
        $this->microsoftAnswers($query, $claims);

        $this->complete($query)->assertConflict()->assertJsonPath('code', 'microsoft_'.$reason);
        $this->assertGuest();
    }

    public function test_a_member_with_the_own_tenant_as_provider_is_no_guest(): void
    {
        $this->linkedUser();
        $query = self::parameters($this->startUrl());
        $this->microsoftAnswers($query, ['acct' => 0, 'idp' => 'https://sts.windows.net/'.self::TENANT.'/']);
        $this->complete($query)->assertOk()->assertJsonPath('status', 'signed_in');
    }

    public function test_a_disabled_account_and_a_webshop_customer_stay_out(): void
    {
        $user = $this->linkedUser(['disabled_at' => now()]);
        $query = self::parameters($this->startUrl());
        $this->microsoftAnswers($query);
        $this->complete($query)->assertConflict()->assertJsonPath('code', 'microsoft_disabled');

        $user->forceFill(['microsoft_object_id' => self::OTHER])->save();
        User::factory()->withRole('klant')->create()->forceFill(['microsoft_tenant_id' => self::TENANT, 'microsoft_object_id' => self::OBJECT])->save();
        $query = self::parameters($this->startUrl());
        $this->microsoftAnswers($query);
        $this->complete($query)->assertConflict()->assertJsonPath('code', 'microsoft_customer');
        $this->assertGuest();
    }

    public function test_a_browser_that_is_already_signed_in_does_not_change_to_another_user(): void
    {
        $this->linkedUser();
        $query = self::parameters($this->startUrl());
        $this->microsoftAnswers($query);
        $other = User::factory()->admin()->create();
        $this->actingAs($other);
        $this->complete($query)->assertConflict()->assertJsonPath('code', 'microsoft_already_in');
        $this->assertAuthenticatedAs($other);
    }

    public function test_turning_off_the_own_two_step_verification_removes_the_link(): void
    {
        $user = $this->linkedUser();
        $this->actingAs($user)->postJson('/api/account/two-factor/disable', ['password' => 'password', 'code' => $this->otp()])->assertOk();
        $this->assertNull($user->refresh()->microsoft_object_id);
        $this->assertDatabaseHas('audit_log', ['event' => 'account.microsoft_unlinked', 'user_id' => $user->id]);
    }

    public function test_a_wrong_state_a_late_return_and_a_broken_off_sign_in_are_refused_without_asking_microsoft(): void
    {
        Http::fake();
        $this->browser('POST', '/api/auth/microsoft/complete')->assertUnprocessable()->assertJsonValidationErrors(['state']);
        $this->complete(['state' => 'nooit-begonnen'])->assertConflict()->assertJsonPath('code', 'microsoft_expired');

        $this->startUrl();
        $this->complete(['state' => 'andere-state'])->assertConflict()->assertJsonPath('code', 'microsoft_expired');

        $query = self::parameters($this->startUrl());
        Carbon::setTestNow(now()->addMinutes(11));
        $this->complete($query)->assertConflict()->assertJsonPath('code', 'microsoft_expired');

        $query = self::parameters($this->startUrl());
        $this->browser('POST', '/api/auth/microsoft/complete', ['state' => $query['state'] ?? '', 'error' => 'access_denied'])
            ->assertConflict()->assertJsonPath('code', 'microsoft_cancelled');
        Http::assertNothingSent();
    }

    public function test_a_refusal_or_failure_of_microsoft_gives_a_clear_message(): void
    {
        $query = self::parameters($this->startUrl());
        Http::fake(['login.microsoftonline.com/*' => Http::sequence()
            ->push(['error' => 'invalid_client', 'error_description' => 'AADSTS7000222: expired'], 401)
            ->push(['error' => 'invalid_grant', 'error_description' => 'AADSTS70008: expired code'], 400)
            ->push(['id_token' => 'geen-token'])
            ->push(['id_token' => 'a.%%%.c'])
            ->whenEmpty(fn () => throw new ConnectionException('weg'))]);
        foreach (['secret_refused', 'refused', 'invalid', 'invalid', 'unreachable'] as $reason) {
            $this->complete($query)->assertConflict()->assertJsonPath('code', 'microsoft_'.$reason);
            $query = self::parameters($this->startUrl());
        }
    }

    public function test_linking_asks_password_and_code_and_mails_the_owner(): void
    {
        $user = User::factory()->admin()->create();
        $this->getJson('/api/account/microsoft')->assertUnauthorized();
        $this->postJson('/api/account/microsoft')->assertUnauthorized();
        $this->deleteJson('/api/account/microsoft')->assertUnauthorized();

        $this->actingAs($user);
        $this->browser('POST', '/api/account/microsoft')->assertUnprocessable()->assertJsonValidationErrors(['password', 'code']);
        $this->browser('POST', '/api/account/microsoft', ['password' => 'fout', 'code' => $this->otp()])->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->browser('POST', '/api/account/microsoft', ['password' => 'password', 'code' => 'code-one-1234'])->assertUnprocessable()->assertJsonValidationErrors(['code']);
        $url = $this->browser('POST', '/api/account/microsoft', ['password' => 'password', 'code' => $this->otp()])->assertOk()->json('url');
        $this->assertIsString($url);
        $query = self::parameters($url);
        $this->assertSame('select_account', $query['prompt'] ?? '');
        $this->microsoftAnswers($query, ['preferred_username' => 'beheer@voorbeeld.nl']);
        $email = $user->email;

        $this->complete($query)->assertOk()->assertExactJson(['status' => 'linked']);
        $this->browser('GET', '/api/account/microsoft')->assertOk()->assertJsonPath('available', true)->assertJsonPath('account', 'beheer@voorbeeld.nl');
        $user->refresh();
        $this->assertSame([self::TENANT, self::OBJECT, $email], [$user->microsoft_tenant_id, $user->microsoft_object_id, $user->email]);
        Mail::assertQueued(SecurityChangeMail::class, fn (SecurityChangeMail $mail): bool => $mail->hasTo($email) && $mail->change === 'Microsoft-account gekoppeld');
        $this->assertDatabaseHas('audit_log', ['event' => 'account.microsoft_linked', 'user_id' => $user->id]);

        $this->browser('DELETE', '/api/account/microsoft')->assertOk();
        $this->assertNull($user->refresh()->microsoft_object_id);
        Mail::assertQueued(SecurityChangeMail::class, fn (SecurityChangeMail $mail): bool => $mail->change === 'Microsoft-account ontkoppeld');
    }

    public function test_a_microsoft_account_belongs_to_one_user_and_a_link_to_who_started_it(): void
    {
        $this->linkedUser();
        $second = User::factory()->admin()->create();
        $this->actingAs($second);
        $query = $this->startLink();
        $this->microsoftAnswers($query);
        $this->complete($query)->assertConflict()->assertJsonPath('code', 'microsoft_taken');
        $this->assertNull($second->refresh()->microsoft_object_id);

        Cache::flush(); // a code of the app works once
        $query = $this->startLink();
        $this->microsoftAnswers($query, ['oid' => self::OTHER]);
        $third = User::factory()->admin()->create();
        $this->actingAs($third);
        $this->complete($query)->assertConflict()->assertJsonPath('code', 'microsoft_other_user');
        $this->assertNull($third->refresh()->microsoft_object_id);
    }

    public function test_resetting_the_second_step_of_a_user_also_removes_the_link(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->linkedUser();
        $this->actingAs(User::factory()->admin()->create());
        $this->deleteJson("/api/team/users/{$user->id}/two-factor")->assertOk();
        $this->assertNull($user->refresh()->microsoft_object_id);

        $user->forceFill(['microsoft_tenant_id' => self::TENANT, 'microsoft_object_id' => self::OBJECT])->save();
        $this->assertSame(0, $this->withoutMockingConsoleOutput()->artisan('auth:reset-2fa', ['email' => $user->email]));
        $this->assertNull($user->refresh()->microsoft_object_id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function linkedUser(array $attributes = []): User
    {
        $user = User::factory()->admin()->create();
        $user->forceFill(['microsoft_tenant_id' => self::TENANT, 'microsoft_object_id' => self::OBJECT, ...$attributes])->save();

        return $user;
    }

    /**
     * A request as the app sends it: from the own address, so Sanctum gives it the session.
     *
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function browser(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->json($method, $uri, $data, ['Referer' => 'http://localhost/']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function startUrl(array $data = []): string
    {
        $url = $this->browser('POST', '/api/auth/microsoft', $data)->assertOk()->json('url');
        $this->assertIsString($url);

        return $url;
    }

    /** @return array<string, string> */
    private function startLink(): array
    {
        $url = $this->browser('POST', '/api/account/microsoft', ['password' => 'password', 'code' => $this->otp()])->assertOk()->json('url');
        $this->assertIsString($url);

        return self::parameters($url);
    }

    /**
     * @param  array<string, string>  $query  of the address at Microsoft
     * @return TestResponse<Response>
     */
    private function complete(array $query): TestResponse
    {
        return $this->browser('POST', '/api/auth/microsoft/complete', ['state' => $query['state'] ?? '', 'code' => 'eenmalige-code']);
    }

    /**
     * The token endpoint of the simulated Microsoft: a good ID token for this sign-in, with these claims changed.
     *
     * @param  array<string, string>  $query
     * @param  array<string, mixed>  $claims
     */
    private function microsoftAnswers(array $query, array $claims = []): void
    {
        $payload = [
            'aud' => self::CLIENT, 'iss' => 'https://login.microsoftonline.com/'.self::TENANT.'/v2.0', 'tid' => self::TENANT, 'oid' => self::OBJECT,
            'nonce' => $query['nonce'] ?? '', 'nbf' => now()->getTimestamp() - 5, 'exp' => now()->getTimestamp() + 3600,
            'preferred_username' => 'collega@voorbeeld.nl', 'amr' => ['pwd', 'mfa'], ...$claims,
        ];
        $token = implode('.', array_map(static fn (string $part): string => rtrim(strtr(base64_encode($part), '+/', '-_'), '='), ['{"alg":"RS256"}', (string) json_encode(array_filter($payload, static fn (mixed $value): bool => $value !== null)), 'handtekening']));
        // A fresh client per answer: an earlier fake in the same test would win.
        Http::swap(new Factory);
        Http::fake(['login.microsoftonline.com/'.self::TENANT.'/oauth2/v2.0/token' => Http::response(['id_token' => $token])]);
    }

    /** @return array<string, string> */
    private static function parameters(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return array_filter($query, 'is_string') |> (static fn (array $all): array => array_combine(array_map(strval(...), array_keys($all)), $all));
    }

    private function otp(): string
    {
        return app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP');
    }
}
