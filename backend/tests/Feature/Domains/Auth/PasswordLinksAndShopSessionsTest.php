<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Team\Invitation;
use App\Domains\Webshop\Accounts\ShopSession;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Every way to choose a new password or to sign an account out everywhere also ends its sessions in the shop, and a link
 * from a mail only works on its own route and as long as that mail promises (Melding: TAK-0392).
 */
final class PasswordLinksAndShopSessionsTest extends TestCase
{
    use RefreshDatabase;

    private const string PASSWORD = 'een-lang-nieuw-wachtwoord';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
        config(['session.driver' => 'database']);
    }

    /** An account with a session in the shop, next to someone else's session that must stay. */
    private function shopper(): User
    {
        $user = User::factory()->withRole('klant')->create(['email' => 'jan@example.nl']);
        app(ShopSessions::class)->start($user);
        app(ShopSessions::class)->start(User::factory()->withRole('klant')->create());

        return $user;
    }

    private function assertSignedOutOfTheShop(User $user): void
    {
        $this->assertSame(0, ShopSession::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, ShopSession::query()->count(), 'the session of someone else stays');
    }

    private static function recoveryToken(User $user): string
    {
        $broker = Password::broker('users');
        self::assertInstanceOf(PasswordBroker::class, $broker);

        return $broker->createToken($user);
    }

    public function test_a_password_chosen_with_the_invitation_link_ends_the_shop_sessions(): void
    {
        $user = $this->shopper();
        self::recoveryToken($user);

        $this->postJson('/api/team/set-password', ['email' => $user->email, 'token' => Invitation::broker()->createToken($user), 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertOk();

        $this->assertSignedOutOfTheShop($user);
        // No other open link of the account survives either.
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertSame(0, DB::table('invitation_tokens')->count());
    }

    public function test_changing_the_own_password_in_the_app_ends_the_shop_sessions(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        app(ShopSessions::class)->start($user);
        Invitation::broker()->createToken($user);

        $this->actingAs($user)->putJson('/api/auth/user/password', ['current_password' => 'password', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertOk();

        $this->assertSame(0, ShopSession::query()->count());
        $this->assertSame(0, DB::table('invitation_tokens')->count());
    }

    public function test_an_administrator_signing_a_user_out_ends_the_shop_sessions(): void
    {
        $user = User::factory()->create();
        app(ShopSessions::class)->start($user);

        $this->actingAs(User::factory()->admin()->create())->postJson("/api/team/users/{$user->id}/logout")->assertOk();

        $this->assertSame(0, ShopSession::query()->count());
    }

    public function test_an_account_that_was_disabled_does_not_get_its_old_shop_session_back(): void
    {
        $user = User::factory()->create();
        app(ShopSessions::class)->start($user);

        $this->actingAs(User::factory()->admin()->create())->postJson("/api/team/users/{$user->id}/disable")->assertOk();

        $this->assertSame(0, ShopSession::query()->count());
    }

    public function test_signing_out_everywhere_else_and_the_emergency_brakes_end_the_shop_sessions(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        app(ShopSessions::class)->start($user);
        // As the SPA: Sanctum only starts a session for the stateful frontend.
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'])->actingAs($user)->postJson('/api/account/sessions/end-others')->assertOk()->assertJsonPath('ended_sessions', 1);
        $this->assertSame(0, ShopSession::query()->count());

        foreach (['auth:revoke-sessions', 'auth:reset-2fa'] as $command) {
            app(ShopSessions::class)->start($user);
            $this->assertSame(0, Artisan::call($command, ['email' => $user->email]));
            $this->assertSame(0, ShopSession::query()->count(), $command);
        }
    }

    public function test_a_recovery_link_does_not_work_on_the_invitation_route(): void
    {
        $user = $this->shopper();
        $token = self::recoveryToken($user);

        $this->postJson('/api/team/set-password', ['email' => $user->email, 'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_open_invitations_move_to_their_own_table_and_recovery_links_do_not(): void
    {
        $migration = require database_path('migrations/0663_create_invitation_tokens_table.php');
        $this->assertIsObject($migration);
        $this->assertTrue(method_exists($migration, 'up') && method_exists($migration, 'down'));
        $migration->down();
        User::factory()->invited()->create(['email' => 'nieuw@example.nl']);
        User::factory()->create(['email' => 'bestaand@example.nl']);
        foreach (['nieuw@example.nl', 'bestaand@example.nl'] as $email) {
            DB::table('password_reset_tokens')->insert(['email' => $email, 'token' => 'x', 'created_at' => now()]);
        }

        $migration->up();

        $this->assertSame(['nieuw@example.nl'], DB::table('invitation_tokens')->pluck('email')->all());
    }
}
