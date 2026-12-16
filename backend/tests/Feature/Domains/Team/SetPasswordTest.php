<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Audit\AuditEntry;
use App\Domains\Team\Invitation;
use App\Domains\Team\SetPasswordMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The set-password screen of the invitation: public, proven by the one-time token from the mail.
 */
final class SetPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const string PASSWORD = 'een-lang-nieuw-wachtwoord';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    }

    public function test_the_token_from_the_invitation_sets_the_password_once(): void
    {
        $user = User::factory()->withRole('installateur')->invited()->unverified()->create(['email' => 'bram@example.com']);
        $token = $this->invite($user);

        $this->postJson('/api/team/set-password', $this->input($token))
            ->assertOk()
            ->assertExactJson(['message' => 'Je wachtwoord is opnieuw ingesteld.']);

        $fresh = User::query()->findOrFail($user->id);
        $this->assertTrue(Hash::check(self::PASSWORD, (string) $fresh->getAuthPassword()));
        $this->assertFalse($fresh->must_change_password);
        $this->assertNotNull($fresh->getAttribute('email_verified_at'));
        $this->assertNotSame($user->getRememberToken(), $fresh->getRememberToken());
        $this->assertFalse(DB::table('password_reset_tokens')->where('email', 'bram@example.com')->exists());
        $this->assertTrue(AuditEntry::query()->where('event', 'auth.password_set')->where('user_id', $user->id)->exists());

        // The link works once.
        $this->postJson('/api/team/set-password', $this->input($token))->assertUnprocessable();
        // And the user can sign in with the chosen password.
        $this->postJson('/api/auth/login', ['email' => 'bram@example.com', 'password' => self::PASSWORD])->assertOk();
    }

    public function test_the_address_is_case_insensitive(): void
    {
        $user = User::factory()->withRole('picker')->invited()->create(['email' => 'bram@example.com']);

        $this->postJson('/api/team/set-password', [...$this->input($this->invite($user)), 'email' => ' Bram@Example.com '])->assertOk();
    }

    public function test_a_wrong_token_and_an_unknown_address_give_the_same_422(): void
    {
        $user = User::factory()->withRole('picker')->invited()->create(['email' => 'bram@example.com']);
        $token = $this->invite($user);

        $wrong = $this->postJson('/api/team/set-password', $this->input('fout-token'))->assertUnprocessable();
        $unknown = $this->postJson('/api/team/set-password', [...$this->input($token), 'email' => 'niemand@example.com'])->assertUnprocessable();

        $wrong->assertJsonPath('errors.email.0', 'Deze link is ongeldig of verlopen.');
        $this->assertSame($wrong->json(), $unknown->json());
        $this->assertTrue($user->fresh()?->must_change_password);
    }

    public function test_an_expired_token_gives_422(): void
    {
        $user = User::factory()->withRole('picker')->invited()->create(['email' => 'bram@example.com']);
        $token = $this->invite($user);

        $this->travel(8)->days();

        $this->postJson('/api/team/set-password', $this->input($token))->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_the_token_is_still_valid_after_six_days(): void
    {
        $user = User::factory()->withRole('picker')->invited()->create(['email' => 'bram@example.com']);
        $token = $this->invite($user);

        $this->travel(6)->days();

        $this->postJson('/api/team/set-password', $this->input($token))->assertOk();
    }

    public function test_a_disabled_account_cannot_set_a_password(): void
    {
        $user = User::factory()->withRole('picker')->invited()->create(['email' => 'bram@example.com']);
        $token = $this->invite($user);
        $user->forceFill(['disabled_at' => now()])->save();

        $this->postJson('/api/team/set-password', $this->input($token))
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Deze link is ongeldig of verlopen.');

        $this->assertFalse(Hash::check(self::PASSWORD, (string) $user->fresh()?->getAuthPassword()));
    }

    public function test_wrong_input_gives_422(): void
    {
        $this->postJson('/api/team/set-password', [])->assertUnprocessable()->assertJsonValidationErrors(['token', 'email', 'password']);
        $this->postJson('/api/team/set-password', [...$this->input('x'), 'password' => 'kort', 'password_confirmation' => 'kort'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/team/set-password', [...$this->input('x'), 'password_confirmation' => 'iets-anders-dan-het-wachtwoord'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_a_leaked_password_is_refused(): void
    {
        $user = User::factory()->withRole('picker')->invited()->create(['email' => 'bram@example.com']);
        $token = $this->invite($user);
        $hash = strtoupper(sha1(self::PASSWORD));
        Http::swap(new HttpFactory);
        Http::fake(['api.pwnedpasswords.com/*' => Http::response(substr($hash, 5).':12')]);

        $this->postJson('/api/team/set-password', $this->input($token))->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_the_route_is_throttled_per_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/team/set-password', $this->input('fout'))->assertUnprocessable();
        }

        $this->postJson('/api/team/set-password', $this->input('fout'))->assertTooManyRequests();
    }

    public function test_the_mail_names_the_user_escapes_and_says_how_long_the_link_works(): void
    {
        $html = (new SetPasswordMail('Bram <b>', 'https://hub.example.test/app/wachtwoord-instellen?token=abc&email=bram%40example.com', 7))->render();

        $this->assertStringContainsString('Hallo Bram &lt;b&gt;,', $html);
        $this->assertStringContainsString('href="https://hub.example.test/app/wachtwoord-instellen?token=abc&amp;email=bram%40example.com"', $html);
        $this->assertStringContainsString('7 dagen geldig', $html);
        $this->assertStringContainsString('1 dag geldig', (new SetPasswordMail('Bram', 'https://hub.example.test', 1))->render());
    }

    public function test_the_mail_says_who_invited_what_the_app_is_shows_the_plain_link_and_the_expiry(): void
    {
        $url = 'https://hub.example.test/app/wachtwoord-instellen?token=abc&email=bram%40example.com';
        $html = (new SetPasswordMail('Bram', $url, 7, 'Tuin BV', 'Daniël'))->render();

        $this->assertStringContainsString('Daniël van Tuin BV heeft een account', $html);
        $this->assertStringContainsString('AquaTech Hub, het bedrijfsplatform', $html);
        $this->assertStringContainsString('<br>'.str_replace('&', '&amp;', $url).'</p>', $html, 'the link as plain text too');
        $this->assertStringContainsString('7 dagen geldig', $html);
        $this->assertStringContainsString('Tuin BV heeft', (new SetPasswordMail('Bram', $url, 7, 'Tuin BV'))->render());
    }

    /** Sends the invitation and returns the token from the link in the queued mail. */
    private function invite(User $user): string
    {
        app(Invitation::class)->send($user);

        $mail = Mail::queued(SetPasswordMail::class)->last();
        $this->assertInstanceOf(SetPasswordMail::class, $mail);
        parse_str((string) parse_url($mail->url, PHP_URL_QUERY), $query);
        $token = $query['token'] ?? null;
        $this->assertIsString($token);

        return $token;
    }

    /**
     * @return array{token: string, email: string, password: string, password_confirmation: string}
     */
    private function input(string $token): array
    {
        return ['token' => $token, 'email' => 'bram@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
    }
}
