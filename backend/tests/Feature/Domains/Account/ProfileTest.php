<?php

namespace Tests\Feature\Domains\Account;

use App\Domains\Auth\SecurityChangeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/account/profile')->assertUnauthorized();
        $this->putJson('/api/account/profile', [])->assertUnauthorized();
    }

    public function test_reads_own_fields_and_preferences_only(): void
    {
        $user = User::factory()->create(['name' => 'Bea', 'email' => 'bea@example.com', 'phone' => '06 12345678', 'preferences' => ['startPage' => 'facturen', 'mailCopy' => true, 'newsSeenAt' => '2026-01-01T00:00:00Z']]);

        $this->actingAs($user)->getJson('/api/account/profile')->assertOk()->assertExactJson([
            'name' => 'Bea', 'email' => 'bea@example.com', 'phone' => '06 12345678', 'start_page' => 'facturen', 'mail_copy' => true,
            'username' => 'bea@example.com', 'role' => '', 'created_at' => $user->created_at?->toIso8601String(), 'version' => '', 'recovery_codes_left' => null,
        ]);
    }

    public function test_updates_name_phone_and_preferences_and_keeps_other_markers(): void
    {
        $user = User::factory()->create(['preferences' => ['newsSeenAt' => '2026-01-01T00:00:00Z']]);

        $this->actingAs($user)->putJson('/api/account/profile', [
            'name' => '  Bea   de Vries ', 'email' => $user->email, 'phone' => '+31 6 12345678', 'start_page' => 'offertes', 'mail_copy' => true,
        ])->assertOk()->assertJsonPath('name', 'Bea de Vries')->assertJsonPath('start_page', 'offertes');

        $user->refresh();
        $this->assertEqualsCanonicalizing(['newsSeenAt' => '2026-01-01T00:00:00Z', 'startPage' => 'offertes', 'mailCopy' => true], $user->preferences);
    }

    public function test_a_different_email_needs_the_current_password(): void
    {
        Mail::fake();
        $user = User::factory()->create(['password' => 'Tuin-Plan-2026!']);
        $oldEmail = $user->email;
        $body = ['name' => $user->name, 'email' => 'nieuw@example.com', 'phone' => '', 'start_page' => '', 'mail_copy' => false];

        $this->actingAs($user)->putJson('/api/account/profile', $body)->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->actingAs($user)->putJson('/api/account/profile', $body + ['current_password' => 'fout'])->assertUnprocessable();
        $this->actingAs($user)->putJson('/api/account/profile', $body + ['current_password' => 'Tuin-Plan-2026!'])->assertOk()->assertJsonPath('email', 'nieuw@example.com');
        Mail::assertQueued(SecurityChangeMail::class, 1);
        Mail::assertQueued(SecurityChangeMail::class, fn (SecurityChangeMail $mail) => $mail->hasTo($oldEmail));
    }

    public function test_email_of_someone_else_is_refused_and_input_is_checked(): void
    {
        $other = User::factory()->create();
        $user = User::factory()->create();
        $base = ['name' => 'X', 'email' => $user->email, 'phone' => '', 'start_page' => '', 'mail_copy' => false];

        $this->actingAs($user)->putJson('/api/account/profile', ['email' => $other->email, 'current_password' => 'x'] + $base)->assertJsonValidationErrors('email');
        $this->actingAs($user)->putJson('/api/account/profile', ['email' => ' '.mb_strtoupper($other->email), 'current_password' => 'password'] + $base)->assertJsonValidationErrors('email');
        $this->actingAs($user)->putJson('/api/account/profile', ['phone' => 'abc'] + $base)->assertJsonValidationErrors('phone');
        $this->actingAs($user)->putJson('/api/account/profile', ['start_page' => '../x'] + $base)->assertJsonValidationErrors('start_page');
        $this->actingAs($user)->putJson('/api/account/profile', ['name' => ''] + $base)->assertJsonValidationErrors('name');
    }

    public function test_counts_recovery_codes_and_turns_2fa_off_with_password_and_code(): void
    {
        $user = User::factory()->create(['password' => 'Tuin-Plan-2026!']);
        $user->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt(json_encode(['aaaa-1111', 'bbbb-2222'])), 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($user)->getJson('/api/account/profile')->assertOk()->assertJsonPath('recovery_codes_left', 2);

        $this->actingAs($user)->postJson('/api/account/two-factor/disable', ['password' => 'fout', 'code' => 'aaaa-1111'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->actingAs($user)->postJson('/api/account/two-factor/disable', ['password' => 'Tuin-Plan-2026!', 'code' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $user->refresh();
        $this->assertNotNull($user->two_factor_confirmed_at);

        $this->actingAs($user)->postJson('/api/account/two-factor/disable', ['password' => 'Tuin-Plan-2026!', 'code' => 'aaaa-1111'])->assertOk();
        $user->refresh();
        $this->assertNull($user->two_factor_confirmed_at);
    }

    public function test_disabling_2fa_needs_sign_in(): void
    {
        $this->postJson('/api/account/two-factor/disable', [])->assertUnauthorized();
    }
}
