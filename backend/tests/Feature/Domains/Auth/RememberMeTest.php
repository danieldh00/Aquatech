<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Audit\AuditEntry;
use App\Domains\Team\AccountActions;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * "Ingelogd blijven" (ADR 0013): a remember cookie after password + 2FA, at most 30 days, and withdrawable.
 */
final class RememberMeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // As the SPA: Sanctum only starts the session (and so reads the remember cookie) for the stateful frontend.
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
        // JSON test requests only send cookies with credentials, like fetch() with credentials: 'include'.
        $this->withCredentials();
    }

    public function test_remember_after_2fa_sets_a_cookie_of_thirty_days(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $cookie = $this->rememberCookie($this->signIn($user, remember: true));

        $this->assertNotNull($cookie);
        $days = ($cookie->getExpiresTime() - time()) / 86400;
        $this->assertEqualsWithDelta(30, $days, 0.1);
        // Same flags as the session cookie: secure (in production), httpOnly, SameSite=Strict.
        $this->assertSame((bool) config('session.secure'), $cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertTrue(AuditEntry::query()->where('event', 'auth.login')->where('context->remember', true)->exists());
    }

    public function test_without_the_choice_there_is_no_remember_cookie(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->assertNull($this->rememberCookie($this->signIn($user, remember: false)));
    }

    public function test_without_confirmed_2fa_remember_is_ignored(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])
            ->assertOk()
            ->assertJson(['two_factor' => false]);

        $this->assertNull($this->rememberCookie($response));
    }

    public function test_the_cookie_signs_in_a_new_browser_session_without_a_code(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $cookie = $this->rememberCookie($this->signIn($user, remember: true));
        $this->assertNotNull($cookie);

        $this->startNewBrowserSession();
        $this->withUnencryptedCookie($cookie->getName(), (string) $cookie->getValue())
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('id', $user->id);
    }

    public function test_ending_other_sessions_withdraws_every_remember_cookie(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->withTwoFactor()->create();
        $cookie = $this->rememberCookie($this->signIn($user, remember: true));
        $this->assertNotNull($cookie);

        $this->postJson('/api/account/sessions/end-others')->assertOk();
        $this->assertTrue(AuditEntry::query()->where('event', 'auth.other_sessions_ended')->where('user_id', $user->id)->exists());

        $this->startNewBrowserSession();
        $this->withUnencryptedCookie($cookie->getName(), (string) $cookie->getValue())
            ->getJson('/api/me')
            ->assertUnauthorized();
    }

    public function test_ending_other_sessions_keeps_the_own_session_and_those_of_others(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->withTwoFactor()->create();
        $other = User::factory()->withTwoFactor()->create();
        $ownSession = Str::random(40);
        $this->insertSession($ownSession, $user->id);
        $this->insertSession(Str::random(40), $user->id);
        $this->insertSession(Str::random(40), $user->id);
        $othersSession = Str::random(40);
        $this->insertSession($othersSession, $other->id);

        $this->actingAs($user)
            ->withCookie(config()->string('session.cookie'), $ownSession)
            ->postJson('/api/account/sessions/end-others')
            ->assertOk()
            ->assertJsonPath('ended_sessions', 2);

        $this->assertSame([$ownSession], DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all());
        $this->assertTrue(DB::table('sessions')->where('id', $othersSession)->exists());
    }

    public function test_without_database_sessions_nothing_is_changed_and_it_says_so(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $token = $user->getRememberToken();

        $this->actingAs($user)->postJson('/api/account/sessions/end-others')->assertStatus(503);

        $this->assertSame($token, $user->fresh()?->getRememberToken());
    }

    public function test_a_password_change_withdraws_the_remember_cookie(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $cookie = $this->rememberCookie($this->signIn($user, remember: true));
        $this->assertNotNull($cookie);

        $user->forceFill(['password' => Hash::make('een-heel-nieuw-wachtwoord')])->save();

        $this->startNewBrowserSession();
        $this->withUnencryptedCookie($cookie->getName(), (string) $cookie->getValue())
            ->getJson('/api/me')
            ->assertUnauthorized();
    }

    public function test_signing_out_withdraws_the_remember_cookie(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $cookie = $this->rememberCookie($this->signIn($user, remember: true));
        $this->assertNotNull($cookie);

        $this->postJson('/api/auth/logout')->assertNoContent();

        $this->startNewBrowserSession();
        $this->withUnencryptedCookie($cookie->getName(), (string) $cookie->getValue())
            ->getJson('/api/me')
            ->assertUnauthorized();
    }

    public function test_blocking_a_member_withdraws_the_remember_cookie(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $member = User::factory()->member()->withTwoFactor()->create();
        $cookie = $this->rememberCookie($this->signIn($member, remember: true));
        $this->assertNotNull($cookie);

        app(AccountActions::class)->block($member, $owner);

        $this->startNewBrowserSession();
        $this->withUnencryptedCookie($cookie->getName(), (string) $cookie->getValue())
            ->getJson('/api/me')
            ->assertUnauthorized();
    }

    public function test_ending_other_sessions_needs_a_signed_in_user(): void
    {
        $this->postJson('/api/account/sessions/end-others')->assertUnauthorized();
    }

    public function test_a_member_may_end_their_own_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $this->actingAs(User::factory()->member()->withTwoFactor()->create())
            ->postJson('/api/account/sessions/end-others')
            ->assertOk();
    }

    public function test_a_builder_may_end_their_own_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $this->actingAs(User::factory()->builder()->withTwoFactor()->create())
            ->postJson('/api/account/sessions/end-others')
            ->assertOk();
    }

    /** @return TestResponse<Response> */
    private function signIn(User $user, bool $remember): TestResponse
    {
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password', 'remember' => $remember])
            ->assertOk()
            ->assertJson(['two_factor' => true]);

        $response = $this->postJson('/api/auth/two-factor-challenge', [
            'code' => (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP'),
        ])->assertNoContent();
        $this->assertAuthenticatedAs($user);

        return $response;
    }

    /** @param  TestResponse<Response>  $response */
    private function rememberCookie(TestResponse $response): ?Cookie
    {
        $guard = Auth::guard('web');
        $this->assertInstanceOf(SessionGuard::class, $guard);

        return $response->getCookie($guard->getRecallerName(), decrypt: false);
    }

    private function insertSession(string $id, string $userId): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $userId, 'ip_address' => '127.0.0.1', 'user_agent' => 'test',
            'payload' => '', 'last_activity' => time(),
        ]);
    }

    /** As if the browser was closed and the session expired: only the cookies remain. */
    private function startNewBrowserSession(): void
    {
        if (config('session.driver') === 'database') {
            DB::table('sessions')->delete();
        }
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }
}
