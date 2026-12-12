<?php

namespace Tests\Feature\Domains\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** gebruikers:wachtwoordlink (ADR 0047): a set-password link without mail, for when the mail does not work yet. */
final class PasswordLinkCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_a_working_link_without_sending_mail(): void
    {
        Mail::fake();
        config(['app.url' => 'https://hub.example.test']);
        $user = User::factory()->create(['email' => 'beheer@example.test']);

        $this->link('Beheer@Example.test')
            ->expectsOutputToContain('https://hub.example.test/app/wachtwoord-instellen?token=')
            ->assertSuccessful();

        Mail::assertNothingQueued();
        $this->assertSame(1, DB::table('password_reset_tokens')->where('email', 'beheer@example.test')->count());
        $this->assertDatabaseHas('audit_log', ['event' => 'auth.password_link_shown', 'user_id' => $user->id]);
    }

    public function test_unknown_or_disabled_account_gets_no_link(): void
    {
        User::factory()->disabled()->create(['email' => 'uit@example.test']);

        $this->link('niemand@example.test')->assertFailed();
        $this->link('uit@example.test')->assertFailed();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    private function link(string $email): PendingCommand
    {
        $command = $this->artisan('gebruikers:wachtwoordlink', ['email' => $email]);
        assert($command instanceof PendingCommand);

        return $command;
    }
}
