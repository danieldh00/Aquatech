<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Auth\SecurityChangeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SecurityChangeMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_gets_a_mail_after_a_password_change(): void
    {
        Mail::fake();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/auth/user/password', [
            'current_password' => 'password',
            'password' => 'een-lang-nieuw-wachtwoord',
            'password_confirmation' => 'een-lang-nieuw-wachtwoord',
        ])->assertOk();

        Mail::assertQueued(SecurityChangeMail::class, fn (SecurityChangeMail $m) => $m->hasTo($user->email)
            && $m->change === 'wachtwoord gewijzigd');
    }

    public function test_owner_gets_a_mail_after_disabling_2fa(): void
    {
        Mail::fake();
        $user = User::factory()->withTwoFactor()->create();
        $user->forceFill(['two_factor_recovery_codes' => encrypt((string) json_encode(['code-one-1234']))])->save();

        $this->actingAs($user)->postJson('/api/account/two-factor/disable', ['password' => 'password', 'code' => 'code-one-1234'])->assertOk();

        Mail::assertQueued(SecurityChangeMail::class, fn (SecurityChangeMail $m) => $m->change === 'tweestapsverificatie uitgeschakeld');
    }

    /**
     * @return iterable<string, array{\Closure(User): object, string}>
     */
    public static function securityEvents(): iterable
    {
        yield 'password' => [fn (User $u) => new PasswordUpdatedViaController($u), 'wachtwoord gewijzigd'];
        yield '2fa confirmed' => [fn (User $u) => new TwoFactorAuthenticationConfirmed($u), 'tweestapsverificatie ingeschakeld'];
        yield '2fa disabled' => [fn (User $u) => new TwoFactorAuthenticationDisabled($u), 'tweestapsverificatie uitgeschakeld'];
        yield 'recovery codes' => [fn (User $u) => new RecoveryCodesGenerated($u), 'nieuwe herstelcodes aangemaakt'];
        yield 'recovery code used' => [fn (User $u) => new RecoveryCodeReplaced($u, 'oude-code'), 'herstelcode gebruikt om in te loggen'];
    }

    /**
     * Guards against Fortify renaming an event or its `user` property, which would silently stop the mail.
     *
     * @param  \Closure(User): object  $event
     */
    #[DataProvider('securityEvents')]
    public function test_every_security_event_mails_the_owner(\Closure $event, string $change): void
    {
        Mail::fake();
        $user = User::factory()->create();

        event($event($user));

        Mail::assertQueued(SecurityChangeMail::class, fn (SecurityChangeMail $m) => $m->hasTo($user->email) && $m->change === $change);
    }

    public function test_a_failed_password_change_sends_nothing(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/auth/user/password', [
            'current_password' => 'fout',
            'password' => 'een-lang-nieuw-wachtwoord',
            'password_confirmation' => 'een-lang-nieuw-wachtwoord',
        ])->assertUnprocessable();

        Mail::assertNothingQueued();
    }

    public function test_mail_shows_the_moment_of_the_change_not_of_rendering(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6)->setTime(9, 0));
        $mail = new SecurityChangeMail('wachtwoord gewijzigd');
        $this->travel(3)->hours();

        $this->assertStringContainsString('06-12-2026 10:00', $mail->render());
    }

    public function test_mail_body_escapes_and_names_the_change(): void
    {
        $html = (new SecurityChangeMail('wachtwoord <gewijzigd>'))->render();

        $this->assertStringContainsString('wachtwoord &lt;gewijzigd&gt;', $html);
        $this->assertStringContainsString('auth:revoke-sessions', $html);
    }
}
