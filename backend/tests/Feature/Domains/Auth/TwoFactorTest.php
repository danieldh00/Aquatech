<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Audit\AuditEntry;
use App\Domains\Auth\LoginDelay;
use App\Domains\Auth\WrongCodesMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_enables_and_confirms_2fa(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $this->postJson('/api/auth/user/two-factor-authentication')->assertOk();
        $this->getJson('/api/auth/user/two-factor-qr-code')->assertOk()->assertJsonStructure(['svg', 'url']);

        // The set-up screen reads the recovery codes before the confirmation and shows them right after it.
        $this->getJson('/api/auth/user/two-factor-recovery-codes')->assertOk()->assertJsonCount(8);
        $this->postJson('/api/auth/user/confirmed-two-factor-authentication', ['code' => $this->otp($user)])->assertOk();

        $this->assertNotNull($user->fresh()?->two_factor_confirmed_at);
        $this->assertTrue(AuditEntry::query()->where('event', '2fa.confirmed')->exists());
    }

    public function test_enabling_2fa_requires_a_recent_password_confirmation(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/auth/user/two-factor-authentication')
            ->assertStatus(423);
    }

    public function test_login_with_2fa_needs_a_valid_code(): void
    {
        $user = $this->userWithConfirmed2fa();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJson(['two_factor' => true]);
        $this->assertGuest();
        $this->getJson('/api/me')->assertUnauthorized();

        $this->postJson('/api/auth/two-factor-challenge', ['code' => '000000'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'De 2FA-code is ongeldig.');
        $this->assertGuest();

        $this->postJson('/api/auth/two-factor-challenge', ['code' => $this->otp($user)])->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->userWithConfirmed2fa();
        $code = $user->recoveryCodes()[0];

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $this->postJson('/api/auth/two-factor-challenge', ['recovery_code' => $code])->assertNoContent();

        $this->assertNotContains($code, $user->fresh()?->recoveryCodes() ?? []);

        $this->postJson('/api/auth/logout')->assertNoContent();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $this->postJson('/api/auth/two-factor-challenge', ['recovery_code' => $code])->assertUnprocessable();
        $this->assertGuest();
        $this->assertTrue(AuditEntry::query()->where('event', '2fa.recovery_code_used')->exists());
    }

    public function test_password_confirmation_is_throttled(): void
    {
        $this->actingAs($user = User::factory()->create());

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/user/confirm-password', ['password' => 'fout'])->assertUnprocessable();
        }

        $this->assertSame(10, AuditEntry::query()->where('event', 'auth.password_confirmation_failed')->where('user_id', $user->id)->count());

        $this->postJson('/api/auth/user/confirm-password', ['password' => 'fout'])->assertTooManyRequests();
        $this->assertTrue(AuditEntry::query()->where('event', 'auth.lockout')->exists());
    }

    public function test_the_routes_of_fortify_cannot_switch_off_or_replace_2fa_that_is_on(): void
    {
        $user = $this->userWithConfirmed2fa();
        $secret = $user->two_factor_secret;
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $this->deleteJson('/api/auth/user/two-factor-authentication')->assertNotFound();
        $this->postJson('/api/auth/user/two-factor-authentication', ['force' => true])->assertConflict()->assertJsonPath('code', 'two_factor_already_on');
        $this->getJson('/api/auth/user/two-factor-secret-key')->assertConflict();
        $this->getJson('/api/auth/user/two-factor-qr-code')->assertConflict();

        $fresh = $user->fresh();
        $this->assertSame($secret, $fresh?->two_factor_secret);
        $this->assertNotNull($fresh?->two_factor_confirmed_at);
    }

    public function test_the_password_alone_does_not_show_or_renew_the_recovery_codes(): void
    {
        $user = $this->userWithConfirmed2fa();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $this->getJson('/api/auth/user/two-factor-recovery-codes')->assertConflict()->assertJsonPath('code', 'two_factor_already_on');
        $this->postJson('/api/auth/user/two-factor-recovery-codes')->assertConflict();
        $this->assertSame(['code-one-1234', 'code-two-5678'], $user->fresh()?->recoveryCodes());
    }

    public function test_new_recovery_codes_need_the_password_and_a_code_of_the_app(): void
    {
        $url = '/api/account/two-factor/recovery-codes';
        $this->postJson($url, ['password' => 'password', 'code' => '123456'])->assertUnauthorized();

        $user = $this->userWithConfirmed2fa();
        $this->actingAs($user);
        $this->postJson($url, ['password' => 'password'])->assertJsonValidationErrors('code');
        $this->postJson($url, ['password' => 'fout', 'code' => $this->otp($user)])->assertJsonValidationErrors('password');
        // A recovery code is not enough: one that leaked would give a whole new set.
        $this->postJson($url, ['password' => 'password', 'code' => 'code-one-1234'])->assertJsonValidationErrors('code');
        $this->assertSame(['code-one-1234', 'code-two-5678'], $user->fresh()?->recoveryCodes());

        $codes = $this->postJson($url, ['password' => 'password', 'code' => $this->otp($user)])->assertOk()->assertJsonCount(8, 'codes')->json('codes');
        $this->assertSame($codes, $user->fresh()->recoveryCodes());
        $this->assertTrue(AuditEntry::query()->where('event', '2fa.recovery_codes_generated')->where('user_id', $user->id)->exists());

        $this->postJson($url, ['password' => 'password', 'code' => '000000'])->assertJsonValidationErrors('code');
        $this->postJson($url, ['password' => 'password', 'code' => '000000'])->assertTooManyRequests();
    }

    public function test_an_account_without_2fa_gets_no_recovery_codes(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/account/two-factor/recovery-codes', ['password' => 'password', 'code' => '123456'])
            ->assertJsonValidationErrors('code');
    }

    public function test_wrong_codes_make_everyone_wait_longer_and_warn_the_owner(): void
    {
        Mail::fake();
        $user = $this->userWithConfirmed2fa();
        $login = fn () => $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $login();
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/auth/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
        }
        Mail::assertNothingQueued();
        $this->postJson('/api/auth/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
        Mail::assertQueued(WrongCodesMail::class, fn (WrongCodesMail $mail): bool => $mail->hasTo($user->email) && str_contains($mail->render(), 'wachtwoord'));

        // Past the limit per minute the sixth one starts the wait: also from another address and after a new password step.
        $this->travel(61)->seconds();
        $this->postJson('/api/auth/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $login();
        $this->postJson('/api/auth/two-factor-challenge', ['code' => $this->otp($user)])->assertTooManyRequests()->assertJsonPath('code', 'login_delayed');
        $this->assertGuest();
        Mail::assertQueuedCount(1);

        // Waiting helps, and a correct code starts the count again.
        $this->travel(61)->seconds();
        $this->postJson('/api/auth/two-factor-challenge', ['code' => 'code-one-1234', 'recovery_code' => 'code-one-1234'])->assertSuccessful();
        $this->assertSame(0, app(LoginDelay::class)->codeRemaining($user->id));
        $this->assertSame(1, app(LoginDelay::class)->codeFailed($user->id));
    }

    public function test_owner_disables_2fa_with_the_password_and_a_code(): void
    {
        $user = $this->userWithConfirmed2fa();

        $this->actingAs($user)->postJson('/api/account/two-factor/disable', ['password' => 'password', 'code' => 'code-one-1234'])->assertOk();

        $fresh = $user->fresh();
        $this->assertNull($fresh?->two_factor_secret);
        $this->assertNull($fresh?->two_factor_confirmed_at);
        $this->assertTrue(AuditEntry::query()->where('event', '2fa.disabled')->where('user_id', $user->id)->exists());
    }

    public function test_two_factor_challenge_is_throttled(): void
    {
        $user = $this->userWithConfirmed2fa();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
        }

        $this->postJson('/api/auth/two-factor-challenge', ['code' => $this->otp($user)])
            ->assertTooManyRequests()
            ->assertJsonPath('message', fn (string $m): bool => str_starts_with($m, 'Te veel pogingen.'));
        $this->assertGuest();
        $this->assertTrue(AuditEntry::query()->where('event', 'auth.lockout')->where('context->scope', 'two-factor')->exists());
    }

    private function userWithConfirmed2fa(): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt((string) json_encode(['code-one-1234', 'code-two-5678'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }

    private function otp(User $user): string
    {
        $secret = decrypt((string) $user->fresh()?->two_factor_secret);

        return (new Google2FA)->getCurrentOtp(is_string($secret) ? $secret : '');
    }
}
