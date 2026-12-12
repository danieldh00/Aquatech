<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Audit\AuditEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_signs_in_without_2fa_and_reaches_me(): void
    {
        $user = User::factory()->create(['email' => 'eigenaar@example.com']);

        $this->postJson('/api/auth/login', ['email' => 'eigenaar@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJson(['two_factor' => false]);

        $this->assertAuthenticatedAs($user);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('id', $user->id);
        $this->assertTrue(AuditEntry::query()->where('event', 'auth.login')->where('user_id', $user->id)->exists());
    }

    public function test_email_is_case_insensitive(): void
    {
        User::factory()->create(['email' => 'eigenaar@example.com']);

        $this->postJson('/api/auth/login', ['email' => 'Eigenaar@Example.com', 'password' => 'password'])->assertOk();
    }

    public function test_wrong_password_gives_422_in_dutch_and_is_audited(): void
    {
        User::factory()->create(['email' => 'eigenaar@example.com']);

        $this->postJson('/api/auth/login', ['email' => 'eigenaar@example.com', 'password' => 'fout'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Deze combinatie van e-mailadres en wachtwoord is onbekend.');

        $this->assertGuest();
        $this->assertTrue(AuditEntry::query()->where('event', 'auth.failed')->exists());
    }

    public function test_a_disabled_account_cannot_sign_in_and_gets_the_same_answer_as_a_wrong_password(): void
    {
        User::factory()->withRole('installateur')->disabled()->create(['email' => 'weg@example.com']);

        $this->postJson('/api/auth/login', ['email' => 'weg@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Deze combinatie van e-mailadres en wachtwoord is onbekend.');

        $this->assertGuest();
    }

    public function test_missing_fields_give_422(): void
    {
        $this->postJson('/api/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_email_as_array_gives_422_not_500(): void
    {
        $this->postJson('/api/auth/login', ['email' => ['x'], 'password' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_sixth_attempt_within_a_minute_is_throttled(): void
    {
        User::factory()->create(['email' => 'eigenaar@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'eigenaar@example.com', 'password' => 'fout'])->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', ['email' => 'eigenaar@example.com', 'password' => 'fout'])
            ->assertTooManyRequests()
            ->assertJsonPath('message', fn (string $m): bool => str_starts_with($m, 'Te veel inlogpogingen.'));
        $this->postJson('/api/auth/login', ['email' => 'eigenaar@example.com', 'password' => 'fout'])->assertTooManyRequests();

        // Repeated 429s within the minute leave a single audit entry.
        $this->assertSame(1, AuditEntry::query()->where('event', 'auth.lockout')->count());
    }

    public function test_twenty_attempts_per_ip_over_all_accounts(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/auth/login', ['email' => "iemand{$i}@example.com", 'password' => 'fout'])->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', ['email' => 'nog-een@example.com', 'password' => 'fout'])->assertTooManyRequests();
    }

    public function test_logout_ends_the_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/auth/logout')->assertNoContent();

        $this->assertGuest('web');
    }

    public function test_registration_and_password_reset_routes_do_not_exist(): void
    {
        $this->postJson('/api/auth/register', [])->assertNotFound();
        $this->postJson('/api/auth/forgot-password', [])->assertNotFound();
    }
}
