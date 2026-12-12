<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Mail\TestMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

final class SendTestMailCommandTest extends TestCase
{
    public function test_queues_a_test_mail(): void
    {
        Mail::fake();

        $command = $this->artisan('mail:test', ['to' => 'eigenaar@example.test']);
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertSuccessful()->run();

        Mail::assertQueued(TestMail::class, fn (TestMail $m) => $m->hasTo('eigenaar@example.test'));
    }

    public function test_rejects_an_invalid_address(): void
    {
        Mail::fake();

        $command = $this->artisan('mail:test', ['to' => 'geen-adres']);
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertFailed()->run();

        Mail::assertNothingQueued();
    }
}
