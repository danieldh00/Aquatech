<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Audit\AuditEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

final class CreateOwnerCommandTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'een-lang-genoeg-wachtwoord';

    /** Body of the faked HIBP range API; empty = no suffix matches, so the password counts as not leaked. */
    private string $hibpBody = '';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['api.pwnedpasswords.com/*' => fn () => Http::response($this->hibpBody)]);
    }

    private function command(string $email, string $password, ?string $repeat = null): PendingCommand
    {
        $command = $this->artisan('auth:create-owner', ['email' => $email, '--name' => 'Daniël']);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command
            ->expectsQuestion('Wachtwoord (min. 12 tekens)', $password)
            ->expectsQuestion('Herhaal het wachtwoord', $repeat ?? $password);
    }

    public function test_creates_the_owner_with_a_hashed_password_and_audit_entry(): void
    {
        $this->command('Eigenaar@Example.com', self::PASSWORD)->assertSuccessful()->run();

        $user = User::query()->select(['id', 'name', 'email', 'password', 'role_id', 'disabled_at'])->sole();
        $this->assertSame('eigenaar@example.com', $user->email);
        $this->assertSame('beheerder', $user->role?->key);
        $this->assertTrue($user->hasRight('beheer'));
        $this->assertSame('Daniël', $user->name);
        $this->assertTrue(Hash::check(self::PASSWORD, (string) $user->getAuthPassword()));
        $this->assertTrue(AuditEntry::query()->where('event', 'owner.created')->where('user_id', $user->id)->exists());
    }

    public function test_refuses_when_an_account_already_exists(): void
    {
        User::factory()->create();

        $command = $this->artisan('auth:create-owner', ['email' => 'tweede@example.com']);
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertFailed()->run();

        $this->assertSame(1, User::query()->count());
    }

    public function test_mismatched_passwords_create_nothing(): void
    {
        $this->command('eigenaar@example.com', self::PASSWORD, self::PASSWORD.'x')->assertFailed()->run();

        $this->assertFalse(User::query()->exists());
    }

    public function test_short_password_and_invalid_email_are_refused(): void
    {
        $this->command('eigenaar@example.com', 'kort')->assertFailed()->run();
        $this->command('geen-adres', self::PASSWORD)->assertFailed()->run();

        $this->assertFalse(User::query()->exists());
    }

    public function test_leaked_password_is_refused(): void
    {
        // HIBP returns the SHA-1 suffix of the password: it appears in a breach.
        $suffix = strtoupper(substr(sha1(self::PASSWORD), 5));
        $this->hibpBody = "{$suffix}:42\n";

        $this->command('eigenaar@example.com', self::PASSWORD)->assertFailed()->run();

        $this->assertFalse(User::query()->exists());
    }

    public function test_empty_password_without_terminal_gets_a_clear_message(): void
    {
        $command = $this->artisan('auth:create-owner', ['email' => 'eigenaar@example.com']);
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsQuestion('Wachtwoord (min. 12 tekens)', '')
            ->expectsOutputToContain('--password-stdin')
            ->assertFailed()
            ->run();
    }
}
