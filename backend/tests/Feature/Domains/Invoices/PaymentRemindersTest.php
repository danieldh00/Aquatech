<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Payments\InvoicePaymentGateway;
use App\Domains\Invoices\Reminders\InvoiceReminder;
use App\Domains\Invoices\Reminders\PaymentReminderMail;
use App\Domains\Invoices\Reminders\PaymentReminders;
use App\Domains\Klanten\Customer;
use App\Domains\Quotes\Quote;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * Payment reminders and dunning letters (ADR 0053): the settings API and the hourly round.
 */
final class PaymentRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(InvoicePaymentGateway::class, new FakeInvoiceGateway);
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'facturen@example.nl']);
        app(InvoiceSettings::class)->saveProfile(['company_name' => 'AquaTech Service', 'iban' => 'NL00BANK0123456789', 'email' => 'info@example.nl']);
        app(Modules::class)->update(['betalingsherinneringen' => true]);
        Mail::fake();
    }

    public function test_settings_need_the_right_facturen_and_days_must_rise(): void
    {
        $this->getJson('/api/invoices/reminders/settings')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/invoices/reminders/settings')->assertForbidden();
        $this->putJson('/api/invoices/reminders/settings', [])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $settings = $this->getJson('/api/invoices/reminders/settings')->assertOk()
            ->assertJsonPath('steps.0.key', 'herinnering')->assertJsonPath('steps.0.days', 7)->assertJsonPath('steps.2.enabled', false)
            ->assertJsonPath('stop_after_days', 90)->assertJsonPath('module_on', true)->assertJsonPath('iban_ready', true)->assertJsonPath('mail_ready', true)
            ->json();
        $this->assertIsArray($settings);

        $steps = $settings['steps'];
        $this->assertIsArray($steps);
        $this->assertIsArray($steps[0]);
        $this->assertIsArray($steps[1]);
        $this->assertIsArray($steps[2]);
        $steps[1]['days'] = 10;
        $this->putJson('/api/invoices/reminders/settings', ['stop_after_days' => 90, 'steps' => $steps])->assertUnprocessable()->assertJsonValidationErrors('steps.1.days');
        $steps[1]['days'] = 21;
        $this->putJson('/api/invoices/reminders/settings', ['stop_after_days' => 30, 'steps' => $steps])->assertUnprocessable()->assertJsonValidationErrors('stop_after_days');
        $this->putJson('/api/invoices/reminders/settings', ['stop_after_days' => 90, 'steps' => [['key' => 'raar']]])->assertUnprocessable();

        $steps[0]['days'] = 10;
        $steps[0]['subject'] = 'Even herinneren: {nummer}';
        $steps[2]['enabled'] = true;
        $this->putJson('/api/invoices/reminders/settings', ['stop_after_days' => 120, 'steps' => $steps])->assertOk()
            ->assertJsonPath('steps.0.days', 10)->assertJsonPath('steps.0.subject', 'Even herinneren: {nummer}')->assertJsonPath('steps.2.enabled', true)
            ->assertJsonPath('stop_after_days', 120);
    }

    public function test_the_round_sends_each_step_once_and_skips_what_is_already_past(): void
    {
        $id = $this->finalInvoice('2026-05-01');
        $due = CarbonImmutable::parse('2026-05-15');

        $this->assertSame(['sent' => 0, 'skipped' => 0], $this->round($due->addDays(6)));
        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round($due->addDays(7)));
        $this->assertSame(['sent' => 0, 'skipped' => 0], $this->round($due->addDays(8)));
        Mail::assertQueued(PaymentReminderMail::class, fn (PaymentReminderMail $mail): bool => $mail->mailSubject === 'Herinnering: factuur '.$this->number($id).' staat nog open'
            && str_contains($mail->text, 'NL00BANK0123456789') && str_contains($mail->text, 'U kunt deze factuur ook direct online betalen') === false
            && $mail->replyAddress === 'info@example.nl');
        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round($due->addDays(21)));
        Mail::assertQueued(PaymentReminderMail::class, fn (PaymentReminderMail $mail): bool => str_contains($mail->text, 'nu 21 dagen over de tijd'));

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/invoices/'.$id)->assertJsonPath('reminders.0.step_key', 'herinnering')->assertJsonPath('reminders.0.status', 'verstuurd')
            ->assertJsonPath('reminders.1.title', 'Aanmaning')->assertJsonPath('reminders.1.days_overdue', 21);

        // A late invoice that missed the first step gets the second at once; the first is recorded as skipped.
        $late = $this->finalInvoice('2026-05-01');
        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round($due->addDays(25)));
        $this->assertSame(['aanmaning' => 'verstuurd', 'herinnering' => 'overgeslagen'], InvoiceReminder::query()->where('invoice_id', $late)->pluck('status', 'step_key')->sortKeys()->all());
    }

    public function test_the_reminder_asks_what_is_left_after_a_partial_credit(): void
    {
        $id = $this->finalInvoice('2026-05-01');
        $lifecycle = app(InvoiceLifecycle::class);
        $credit = $lifecycle->creditPart(Invoice::query()->findOrFail($id), static fn (array $open): array => array_map(static fn (): int => 40, $open), [], 'Test', null);
        $this->assertNotNull($credit);
        $lifecycle->finalize($credit, null);

        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round(CarbonImmutable::parse('2026-05-22')));
        Mail::assertQueued(PaymentReminderMail::class, fn (PaymentReminderMail $mail): bool => str_contains($mail->text, '72,60') && ! str_contains($mail->text, '121,00'));
    }

    public function test_paid_opted_out_without_address_and_after_the_stop_nothing_is_mailed(): void
    {
        $paid = $this->finalInvoice('2026-05-01');
        $this->postJson('/api/invoices/'.$paid.'/paid', ['paid' => true])->assertOk();

        $customer = new Customer;
        $customer->forceFill(['name' => 'Geen herinneringen', 'email' => 'nee@example.com', 'reminders_off' => true])->save();
        $this->finalInvoice('2026-05-01', ['customer_id' => $customer->id]);
        $noAddress = $this->finalInvoice('2026-05-01', ['customer' => ['name' => 'Zonder adres']]);
        $old = $this->finalInvoice('2026-01-01');

        $this->assertSame(['sent' => 0, 'skipped' => 1], $this->round(CarbonImmutable::parse('2026-05-25')));
        Mail::assertNothingQueued();
        $this->assertSame('Geen geldig e-mailadres van de klant.', InvoiceReminder::query()->where('invoice_id', $noAddress)->value('reason'));
        $this->assertFalse(InvoiceReminder::query()->where('invoice_id', $old)->exists());
    }

    public function test_without_a_general_iban_only_the_kind_with_its_own_account_is_reminded(): void
    {
        $trade = $this->finalInvoice('2026-05-01');
        $installation = $this->finalInvoice('2026-05-01');
        $quote = new Quote;
        $quote->forceFill(['number' => 'OF-TEST-1', 'kind' => 'installatie', 'quote_date' => '2026-04-01', 'valid_until' => '2026-05-01', 'customer' => ['name' => 'Test Klant'], 'vat_breakdown' => []])->save();
        Invoice::query()->whereKey($installation)->update(['quote_id' => $quote->id]);
        app(InvoiceSettings::class)->saveProfile(['company_name' => 'AquaTech Service', 'iban' => '']);
        app(Settings::class)->set('documentLayoutInstallation', ['companyIban' => 'NL02RABO0123456789']);

        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round(CarbonImmutable::parse('2026-05-25')));
        $this->assertTrue(InvoiceReminder::query()->where('invoice_id', $installation)->exists());
        $this->assertFalse(InvoiceReminder::query()->where('invoice_id', $trade)->exists(), 'stays open until there is an account');
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/invoices/reminders/settings')->assertOk()->assertJsonPath('iban_ready', true);
    }

    public function test_nothing_without_module_mail_or_iban_and_a_failed_mail_shows(): void
    {
        $id = $this->finalInvoice('2026-05-01');
        $day = CarbonImmutable::parse('2026-05-25');

        app(Modules::class)->update(['betalingsherinneringen' => false]);
        $this->assertSame(['sent' => 0, 'skipped' => 0], $this->round($day));
        app(Modules::class)->update(['betalingsherinneringen' => true]);
        app(InvoiceSettings::class)->saveProfile(['company_name' => 'AquaTech Service', 'iban' => '']);
        $this->assertSame(['sent' => 0, 'skipped' => 0], $this->round($day));
        app(InvoiceSettings::class)->saveProfile(['company_name' => 'AquaTech Service', 'iban' => 'NL00BANK0123456789']);
        config(['services.microsoft_graph.client_secret' => '']);
        $this->assertSame(['sent' => 0, 'skipped' => 0], $this->round($day));
        config(['services.microsoft_graph.client_secret' => 'secret']);

        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round($day));
        $reminder = InvoiceReminder::query()->where('invoice_id', $id)->firstOrFail();
        (new PaymentReminderMail($reminder->id, $id, 'x', 'y', null))->failed(new RuntimeException('Graph weg'));
        $this->assertSame('mislukt', InvoiceReminder::query()->whereKey($reminder->id)->value('status'));
    }

    public function test_an_english_invoice_gets_the_english_text_with_the_pay_link(): void
    {
        app(Settings::class)->set('appPublicUrl', 'https://aquatech.test/');
        $this->finalInvoice('2026-05-01', ['language' => 'en']);
        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round(CarbonImmutable::parse('2026-05-22')));
        Mail::assertQueued(PaymentReminderMail::class, fn (PaymentReminderMail $mail): bool => str_starts_with($mail->mailSubject, 'Reminder: invoice')
            && str_contains($mail->text, 'You can also pay this invoice online right away: https://aquatech.test/api/public/invoices/'));
    }

    public function test_an_invoice_that_never_reached_the_customer_is_not_reminded(): void
    {
        $id = $this->finalInvoice('2026-05-01');
        Invoice::query()->whereKey($id)->update(['sent_at' => null]);
        $day = CarbonImmutable::parse('2026-05-25');
        $this->assertSame(['sent' => 0, 'skipped' => 0], $this->round($day));
        $this->getJson('/api/invoices?status=niet_verstuurd')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.open_cents', 12100);

        // Given on paper: it counts as received, and the reminder follows by mail.
        $this->travelTo($day);
        $this->putJson("/api/invoices/{$id}/follow-up", ['handed_over' => true])->assertOk()->assertJsonPath('handed_over_at', '2026-05-25T00:00:00Z');
        $this->getJson('/api/invoices?status=niet_verstuurd')->assertOk()->assertJsonPath('total', 0);
        $this->assertSame(['sent' => 0, 'skipped' => 0], $this->round($day->addDays(2)), 'not right after it was handed over');
        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round($day->addDays(3)));

        $this->putJson("/api/invoices/{$id}/follow-up", ['handed_over' => false])->assertOk()->assertJsonPath('handed_over_at', null);
        $this->assertSame(['sent' => 0, 'skipped' => 0], $this->round($day->addDays(20)));
    }

    public function test_an_invoice_mailed_after_its_due_date_is_not_reminded_the_same_day(): void
    {
        $id = $this->finalInvoice('2026-05-01');
        Invoice::query()->whereKey($id)->update(['sent_at' => '2026-05-25 08:00:00+00']);
        $this->assertSame(['sent' => 0, 'skipped' => 0], $this->round(CarbonImmutable::parse('2026-05-25')));
        $this->assertSame(['sent' => 0, 'skipped' => 0], $this->round(CarbonImmutable::parse('2026-05-27')));
        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round(CarbonImmutable::parse('2026-05-29')));
    }

    public function test_a_paused_invoice_waits_and_counts_from_the_agreed_day(): void
    {
        $paused = $this->finalInvoice('2026-05-01');
        $this->travelTo('2026-05-10 09:00:00');
        $this->putJson("/api/invoices/{$paused}/follow-up", ['no_reminder_until' => '2026-06-10'])->assertOk()->assertJsonPath('no_reminder_until', '2026-06-10')->assertJsonPath('handed_over_at', null);
        $other = $this->finalInvoice('2026-05-01');

        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round(CarbonImmutable::parse('2026-05-22')), 'only the other invoice');
        $this->assertSame([$other], InvoiceReminder::query()->pluck('invoice_id')->all());
        Invoice::query()->whereKey($other)->update(['status' => Invoice::PAID]);

        $this->assertSame(['sent' => 0, 'skipped' => 0], $this->round(CarbonImmutable::parse('2026-06-16')));
        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round(CarbonImmutable::parse('2026-06-17')));
        $this->assertSame('herinnering', InvoiceReminder::query()->where('invoice_id', $paused)->value('step_key'), 'not straight to the dunning letter');

        $this->putJson("/api/invoices/{$paused}/follow-up", ['no_reminder_until' => null])->assertOk()->assertJsonPath('no_reminder_until', null);
        $this->assertSame(['sent' => 1, 'skipped' => 0], $this->round(CarbonImmutable::parse('2026-06-25')));
    }

    public function test_the_follow_up_checks_rights_input_and_state(): void
    {
        $id = $this->finalInvoice('2026-05-01');
        $url = "/api/invoices/{$id}/follow-up";
        $this->putJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('handed_over');
        $this->putJson($url, ['no_reminder_until' => '31-12-2026'])->assertUnprocessable()->assertJsonValidationErrors('no_reminder_until');
        $this->putJson($url, ['no_reminder_until' => now()->addYears(2)->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('no_reminder_until');
        $this->putJson('/api/invoices/0193a1c2-7d4e-7f00-8a00-000000000000/follow-up', ['handed_over' => true])->assertNotFound();

        $this->postJson("/api/invoices/{$id}/paid", ['paid' => true])->assertOk();
        $this->putJson($url, ['handed_over' => true])->assertConflict()->assertJsonPath('code', 'nothing_to_remind');

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->putJson($url, ['handed_over' => true])->assertForbidden();
        $this->app->make('auth')->forgetGuards();
        $this->putJson($url, ['handed_over' => true])->assertUnauthorized();
    }

    /**
     * @return array{sent: int, skipped: int}
     */
    private function round(CarbonImmutable $day): array
    {
        return app(PaymentReminders::class)->run($day);
    }

    /**
     * A final invoice of 14 days payment term.
     *
     * @param  array<string, mixed>  $extra
     */
    private function finalInvoice(string $date, array $extra = []): string
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/invoices', [
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'],
            'invoice_date' => $date,
            'payment_days' => 14,
            'lines' => [['description' => 'Sproeier', 'quantity' => '1', 'unit_price_cents' => 10000, 'vat_rate' => 21]],
            ...$extra,
        ])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();
        // The customer has it: without that no invoice is reminded (Melding: TAK-0540).
        Invoice::query()->whereKey($id)->update(['sent_at' => $date.' 10:00:00+00']);

        return $id;
    }

    private function number(string $id): string
    {
        $number = Invoice::query()->whereKey($id)->value('number');
        $this->assertIsString($number);

        return $number;
    }
}
