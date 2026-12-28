<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Quotes\FollowUp\QuoteFollowUps;
use App\Domains\Quotes\FollowUp\QuoteFollowUpSettings;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteMail;
use App\Domains\Settings\Modules;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * The quote follow-up (ADR 0133): the settings API with the module switch and the hourly round that reminds a sent
 * quote without an answer once or twice, never twice for the same step, never for an answered or expired quote.
 */
final class QuoteFollowUpTest extends TestCase
{
    use FakesPdok;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'offertes@example.nl']);
        Mail::fake();
    }

    public function test_settings_need_sign_in_and_the_right_beheer(): void
    {
        $this->getJson('/api/admin/quote-follow-up')->assertUnauthorized();
        $this->putJson('/api/admin/quote-follow-up', [])->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/admin/quote-follow-up')->assertForbidden();
        $this->putJson('/api/admin/quote-follow-up', ['enabled' => true, 'after_days' => 7, 'max_reminders' => 1])->assertForbidden();
    }

    public function test_beheer_reads_validates_and_saves_with_the_module_switch(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/quote-follow-up')->assertOk()
            ->assertJsonPath('enabled', false)->assertJsonPath('after_days', 7)->assertJsonPath('max_reminders', 1)
            ->assertJsonPath('mail_ready', true)->assertJsonPath('address_ready', true);

        $this->putJson('/api/admin/quote-follow-up', ['enabled' => true, 'after_days' => 1, 'max_reminders' => 1])->assertUnprocessable()->assertJsonValidationErrors('after_days');
        $this->putJson('/api/admin/quote-follow-up', ['enabled' => true, 'after_days' => 61, 'max_reminders' => 1])->assertUnprocessable()->assertJsonValidationErrors('after_days');
        $this->putJson('/api/admin/quote-follow-up', ['enabled' => true, 'after_days' => 7, 'max_reminders' => 3])->assertUnprocessable()->assertJsonValidationErrors('max_reminders');
        $this->putJson('/api/admin/quote-follow-up', ['after_days' => 7, 'max_reminders' => 1])->assertUnprocessable()->assertJsonValidationErrors('enabled');

        $this->putJson('/api/admin/quote-follow-up', ['enabled' => true, 'after_days' => 10, 'max_reminders' => 2])->assertOk()
            ->assertJsonPath('enabled', true)->assertJsonPath('after_days', 10)->assertJsonPath('max_reminders', 2);
        $this->assertTrue(app(Modules::class)->isOn('offerte-opvolging'));
        $this->assertSame(['after_days' => 10, 'max_reminders' => 2], app(QuoteFollowUpSettings::class)->get());
        $this->putJson('/api/admin/quote-follow-up', ['enabled' => false, 'after_days' => 10, 'max_reminders' => 2])->assertOk()->assertJsonPath('enabled', false);
        $this->assertFalse(app(Modules::class)->isOn('offerte-opvolging'));
    }

    public function test_the_round_sends_once_per_step_and_never_for_answered_or_expired_quotes(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['offerte-opvolging' => true]);
        $this->putJson('/api/admin/quote-follow-up', ['enabled' => true, 'after_days' => 7, 'max_reminders' => 2])->assertOk();
        $sent = CarbonImmutable::parse('2026-06-01 10:00:00');
        $open = $this->sentQuote($sent, 'Gazon Jansen');
        $answered = $this->sentQuote($sent, 'Al akkoord');
        $expired = $this->sentQuote($sent, 'Verlopen');
        $failed = $this->sentQuote($sent, 'Nooit aangekomen');
        Quote::query()->whereKey($failed)->update(['send_error' => 'De mail kon niet worden verstuurd.']);
        Quote::query()->whereKey($answered)->update(['status' => 'akkoord', 'acceptance' => ['name' => 'Jan']]);
        Quote::query()->whereKey($expired)->update(['valid_until' => '2026-06-05']);
        Mail::fake();

        $runner = app(QuoteFollowUps::class);
        $this->assertSame(['sent' => 0, 'skipped' => 0, 'failed' => 0], $runner->run($sent->addDays(6)));
        $this->assertSame(['sent' => 1, 'skipped' => 1, 'failed' => 0], $runner->run($sent->addDays(8)));
        Mail::assertQueued(QuoteMail::class, 1);
        Mail::assertQueued(QuoteMail::class, fn (QuoteMail $mail): bool => $mail->hasTo('klant@example.com')
            && str_starts_with($mail->mailSubject, 'Herinnering: offerte ') && str_contains($mail->text, '/app/offerte#t=') && str_contains($mail->text, 'gazon jansen'));
        $this->assertSame(['sent' => 0, 'skipped' => 0, 'failed' => 0], $runner->run($sent->addDays(9)));

        // The second reminder comes after the same time again, and then it stops.
        $this->assertSame(['sent' => 1, 'skipped' => 0, 'failed' => 0], $runner->run($sent->addDays(16)));
        $this->assertSame(['sent' => 0, 'skipped' => 0, 'failed' => 0], $runner->run($sent->addDays(30)));
        $this->assertSame(2, Quote::query()->select(Quote::COLUMNS)->whereKey($open)->firstOrFail()->followup_count);
        $this->assertSame(0, Quote::query()->select(Quote::COLUMNS)->whereKey($answered)->firstOrFail()->followup_count);
    }

    public function test_nothing_goes_out_with_the_module_off_and_a_quote_too_old_gets_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $sent = CarbonImmutable::parse('2026-06-01 10:00:00');
        $this->sentQuote($sent, 'Oud');
        Mail::fake();

        $this->assertSame(['sent' => 0, 'skipped' => 0, 'failed' => 0], app(QuoteFollowUps::class)->run($sent->addDays(10)));
        app(Modules::class)->update(['offerte-opvolging' => true]);
        // 7 days and one reminder: older than 14 days is out of range.
        $this->assertSame(['sent' => 0, 'skipped' => 0, 'failed' => 0], app(QuoteFollowUps::class)->run($sent->addDays(20)));
        Mail::assertNothingQueued();
    }

    public function test_sending_a_quote_again_starts_the_follow_up_over(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['offerte-opvolging' => true]);
        $sent = CarbonImmutable::parse('2026-06-01 10:00:00');
        $id = $this->sentQuote($sent, 'Opnieuw');
        $this->assertSame(1, app(QuoteFollowUps::class)->run($sent->addDays(8))['sent']);

        $this->postJson('/api/quotes/'.$id.'/send', ['to' => 'klant@example.com'])->assertOk();
        $quote = Quote::query()->select(Quote::COLUMNS)->whereKey($id)->firstOrFail();
        $this->assertSame(0, $quote->followup_count);
        $this->assertNull($quote->followup_at);
        // Just sent again: no reminder before the days have passed.
        $this->assertSame(0, app(QuoteFollowUps::class)->run(CarbonImmutable::now()->addDay())['sent']);
    }

    /** A sent quote with a public link, made through the API and then moved to the given moment. */
    private function sentQuote(CarbonImmutable $sentAt, string $title): string
    {
        $draft = [
            'title' => $title,
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [['description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal']],
        ];
        $id = $this->postJson('/api/quotes', $draft)->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->postJson('/api/quotes/'.$id.'/send', ['to' => 'klant@example.com'])->assertOk();
        Quote::query()->whereKey($id)->update(['sent_at' => $sentAt, 'valid_until' => $sentAt->addDays(60)->toDateString()]);

        return $id;
    }
}
