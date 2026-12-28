<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Domains\Invoices\InvoiceMail;
use App\Domains\Invoices\InvoiceSender;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Payments\InvoicePayments;
use App\Domains\Invoices\Pdf\EpcQr;
use App\Domains\Invoices\Pdf\InvoicePdf;
use App\Domains\Invoices\Reminders\InvoiceReminder;
use App\Domains\Invoices\Reminders\PaymentReminderMail;
use App\Domains\Invoices\Reminders\PaymentReminders;
use App\Domains\Mail\MailTexts;
use App\Domains\Quotes\Instalments\InstalmentPlans;
use App\Domains\Quotes\Instalments\InstalmentRound;
use App\Domains\Quotes\Instalments\PaymentSchedules;
use App\Domains\Quotes\Instalments\QuoteInstalment;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteDecisionMail;
use App\Domains\Quotes\QuoteFlow;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Settings\Modules;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ConfiguresMail;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * Payment moments of a quote (ADR 0176, Melding: TAK-0402): the schedules, the plan on a quote, asking the instalments and
 * their reminders. The quote of these tests is € 130,08 incl. VAT.
 */
final class QuoteInstalmentsTest extends TestCase
{
    use ConfiguresMail;
    use FakesPdok;
    use RefreshDatabase;

    private const int TOTAL = 13008;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
        $this->configureMail();
        app(InvoiceSettings::class)->saveProfile(['company_name' => 'AquaTech Service', 'iban' => 'NL00BANK0123456789', 'email' => 'info@example.nl']);
        Mail::fake();
    }

    public function test_routes_need_sign_in_the_right_and_an_own_quote(): void
    {
        $schedules = $this->schedules();
        $this->getJson('/api/quotes/payment-schedules')->assertUnauthorized();
        $this->putJson('/api/quotes/payment-schedules', $schedules)->assertUnauthorized();
        $any = '/api/quotes/'.Str::uuid().'/instalments';
        $this->getJson($any)->assertUnauthorized();
        $this->putJson($any)->assertUnauthorized();
        $this->postJson($any.'/'.Str::uuid().'/invoice')->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create());
        $id = $this->quote($this->plan());
        $row = $this->rows($id)[0]->id;

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/quotes/payment-schedules')->assertForbidden();
        $this->putJson('/api/quotes/payment-schedules', $schedules)->assertForbidden();
        $this->getJson("/api/quotes/{$id}/instalments")->assertForbidden();
        $this->putJson("/api/quotes/{$id}/instalments", ['method' => 'online', 'rows' => $this->plan()['rows']])->assertForbidden();
        $this->postJson("/api/quotes/{$id}/instalments/{$row}/invoice")->assertForbidden();

        // Someone who only has the own quotes.
        $body = ['method' => 'online', 'rows' => $this->plan()['rows']];
        $this->actingAs(User::factory()->withRights('offertes.volledig', 'facturen.volledig')->create());
        $this->getJson("/api/quotes/{$id}/instalments")->assertNotFound();
        $this->putJson("/api/quotes/{$id}/instalments", $body)->assertNotFound();
        $this->postJson("/api/quotes/{$id}/instalments/{$row}/invoice")->assertNotFound();

        $this->actingAs(User::factory()->admin()->create());
        $other = $this->quote($this->plan());
        $this->postJson("/api/quotes/{$other}/instalments/{$row}/invoice")->assertNotFound();
        $this->putJson('/api/quotes/'.Str::uuid().'/instalments', $body)->assertNotFound();
        $this->putJson("/api/quotes/{$other}/instalments", ['method' => 'online', 'rows' => $this->plan([4000, 6000], ['akkoord', 'datum'])['rows']])->assertUnprocessable();
        $this->getJson('/api/quotes/'.Str::uuid().'/instalments')->assertNotFound();
        $this->postJson("/api/quotes/{$id}/instalments/".Str::uuid().'/invoice')->assertNotFound();
    }

    public function test_schedules_are_checked_saved_and_give_a_new_quote_its_plan(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/quotes/payment-schedules')->assertOk()->assertJsonPath('schedules.0.name', 'Installatie 40-25-35')
            ->assertJsonPath('moments.0.name', 'Bij akkoord')->assertJsonPath('defaults.installatie', null);
        // Nothing is a default until someone picks it: a quote stays without a plan.
        $this->assertSame([], $this->rows($this->id($this->draft())));

        $schedules = $this->schedules();
        $wrong = $schedules;
        $wrong['schedules'][0]['rows'][0]['pct_bp'] = 4000;
        $this->putJson('/api/quotes/payment-schedules', $wrong)->assertUnprocessable()->assertJsonValidationErrors('schedules.0.rows');
        $wrong = $schedules;
        $wrong['moments'] = [];
        $this->putJson('/api/quotes/payment-schedules', $wrong)->assertUnprocessable()->assertJsonValidationErrors('schedules.0.rows');

        $this->putJson('/api/quotes/payment-schedules', $schedules)->assertOk()->assertJsonPath('schedules.0.key', 'eigen')->assertJsonPath('moments.6.name', 'Na keuring')->assertJsonPath('defaults.installatie', 'eigen');
        $this->assertNull(app(PaymentSchedules::class)->defaultFor(Quote::TRADE));
        $id = $this->id($this->draft());
        $this->getJson("/api/quotes/{$id}")->assertJsonPath('payment_plan.schedule', 'Eigen schema')->assertJsonPath('payment_plan.method', 'overschrijving')
            ->assertJsonPath('payment_plan.rows.1.moment_name', 'Na keuring')->assertJsonPath('payment_plan.rows.0.amount_cents', 6504)->assertJsonPath('payment_plan.rows.0.status', 'wacht');
        // An explicit empty plan wins from the default.
        $this->assertSame([], $this->rows($this->id([...$this->draft(), 'payment_plan' => null])));
    }

    public function test_a_quote_keeps_copies_and_changes_its_plan_and_never_shows_it_to_the_customer(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $draft = [...$this->draft(), 'payment_plan' => $this->plan(), 'deposit' => ['on' => true, 'type' => 'pct', 'bp' => 3000]];
        $this->postJson('/api/quotes', [...$draft, 'payment_plan' => $this->plan([5000, 4000])])->assertUnprocessable()->assertJsonValidationErrors('payment_plan.rows');
        $this->postJson('/api/quotes/preview', $draft)->assertOk()->assertJsonPath('instalments.0.amount_cents', 5203)->assertJsonPath('instalments.2.amount_cents', self::TOTAL - 5203 - 3252)->assertJsonPath('deposit_amount_cents', 0);
        $id = $this->id($draft);
        // A save without the plan leaves it alone, and it never makes the customer accept another version.
        $this->putJson("/api/quotes/{$id}", $this->draft())->assertOk()->assertJsonCount(3, 'payment_plan.rows');
        $this->putJson("/api/quotes/{$id}", [...$this->draft(), 'payment_plan' => $this->plan([10000])])->assertOk()->assertJsonCount(1, 'payment_plan.rows');
        $book = app(QuoteBook::class);
        $version = $book->version($book->fresh($id));
        app(InstalmentPlans::class)->store($book->fresh($id), ['schedule' => 'x', 'method' => 'online', 'rows' => PaymentSchedules::rows($this->plan([5000, 2500, 2500])['rows'])]);
        $this->assertSame($version, $book->version($book->fresh($id)));

        $copy = $this->postJson("/api/quotes/{$id}/copy")->assertCreated()->json('id');
        $this->assertIsString($copy);
        $this->assertSame([5000, 2500, 2500], array_column($this->rows($copy), 'pct_bp'));

        $url = $this->postJson("/api/quotes/{$id}/share")->assertOk()->json('share.url');
        $this->assertIsString($url);
        $public = $this->getJson('/api/public/quote', ['X-Offerte-Token' => Str::after($url, '#t=')])->assertOk()->getContent();
        $this->assertStringNotContainsString('payment_plan', (string) $public);
        $this->assertStringNotContainsString('ermijn', (string) $public);
    }

    public function test_a_copy_keeps_a_payment_moment_that_was_removed_from_the_settings(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/quotes/payment-schedules', $this->schedules())->assertOk();
        $id = $this->id($this->draft());
        $this->putJson('/api/quotes/payment-schedules', ['moments' => [], 'schedules' => [], 'defaults' => ['handel' => null, 'installatie' => null], 'material_days' => 5])->assertOk();

        $copy = $this->postJson("/api/quotes/{$id}/copy")->assertCreated()->assertJsonPath('payment_plan.rows.1.moment_name', 'Na keuring')->json('id');
        $this->assertIsString($copy);
        // The copy can be saved with that moment, a new quote cannot get it.
        $plan = $this->plan([5000, 5000], ['akkoord', 'keuring']);
        $this->putJson("/api/quotes/{$copy}", [...$this->draft(), 'payment_plan' => $plan])->assertOk();
        $this->postJson('/api/quotes', [...$this->draft(), 'payment_plan' => $plan])->assertUnprocessable();
    }

    public function test_the_acceptance_mails_the_first_payment_request_and_the_rest_adds_up_to_the_quote(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->quote($this->plan());
        $rows = $this->rows($id);
        $first = Invoice::query()->where('quote_id', $id)->sole();
        $this->assertSame([Invoice::FINAL, 5203], [$first->status, $first->total_cents]);
        Mail::assertQueued(InvoiceMail::class, static fn (InvoiceMail $mail): bool => $mail->mailSubject === 'Betaalverzoek termijn 1 van 3, offerte '.Quote::query()->findOrFail($id)->number
            && str_contains($mail->text, 'over naar NL00BANK0123456789 ten name van AquaTech Service, onder vermelding van '.$first->number) && ! str_contains($mail->text, 'online'));
        $this->getJson("/api/quotes/{$id}")->assertJsonPath('payment_plan.rows.0.status', 'aangevraagd')->assertJsonPath('payment_plan.rows.1.status', 'wacht')->assertJsonPath('invoices.0.instalment', true);

        // The second one by hand: a draft to check.
        $second = $this->postJson("/api/quotes/{$id}/instalments/{$rows[1]->id}/invoice")->assertCreated()->json('invoice_id');
        $this->assertIsString($second);
        $this->postJson("/api/quotes/{$id}/instalments/{$rows[1]->id}/invoice")->assertCreated()->assertJsonPath('invoice_id', $second);
        $this->getJson("/api/quotes/{$id}")->assertJsonPath('payment_plan.rows.1.status', 'klaargezet');
        $this->postJson("/api/quotes/{$id}/instalments/{$rows[2]->id}/invoice")->assertConflict()->assertJsonPath('code', 'deposit_draft');
        $this->postJson("/api/invoices/{$second}/finalize")->assertOk();

        $this->postJson("/api/quotes/{$id}/instalments/{$rows[2]->id}/invoice")->assertCreated();
        $this->assertSame(self::TOTAL, (int) Invoice::query()->where('quote_id', $id)->sum('total_cents'));
        $final = Invoice::query()->where('quote_id', $id)->whereNull('deposit')->sole();
        $this->assertStringContainsString('Af: gefactureerde termijnen', $final->lines()->where('is_deposit', true)->sole()->description);
        $this->getJson("/api/quotes/{$id}")->assertJsonPath('payment_plan.rows.2.status', 'klaargezet')->assertJsonPath('payment_plan.can_change', false);
        $this->assertStringStartsWith('%PDF', app(InvoicePdf::class)->render(app(InvoiceBook::class)->fresh($first->id)));
    }

    public function test_without_the_mail_event_or_its_module_the_first_request_is_only_prepared(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['aanbetaling-automatisch' => false]);
        $id = $this->quote($this->plan());
        $this->assertSame(Invoice::DRAFT, Invoice::query()->where('quote_id', $id)->sole()->status);
        Mail::assertNotQueued(InvoiceMail::class);
        Mail::assertQueued(QuoteDecisionMail::class, static fn (QuoteDecisionMail $mail): bool => str_contains($mail->mailSubject, 'staat klaar') && $mail->hasTo('info@example.nl'));
        $tasks = array_column((array) $this->getJson('/api/tasks')->assertOk()->json('tasks'), 'count', 'key');
        $this->assertSame(1, $tasks['termijn-controleren'] ?? 0);

        // With Facturen off nothing happens at all.
        app(Modules::class)->update(['facturen' => false]);
        $this->assertSame(0, Invoice::query()->where('quote_id', $this->quote($this->plan()))->count());
    }

    /**
     * @param  list<int>  $percentages
     */
    #[DataProvider('splits')]
    public function test_every_split_adds_up_to_the_total(int $total, array $percentages): void
    {
        $this->assertSame($total, array_sum(InstalmentPlans::amounts($total, $percentages)));
    }

    /**
     * @return array<string, array{int, list<int>}>
     */
    public static function splits(): array
    {
        return ['thirds' => [100, [3333, 3333, 3334]], 'one cent' => [1, [5000, 5000]], 'odd' => [99999, [1250, 2525, 6225]], 'nothing' => [0, [4000, 6000]]];
    }

    public function test_two_vat_rates_are_billed_to_the_cent(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $draft = $this->draft();
        $draft['lines'][1]['vat_rate'] = 9;
        $id = $this->id([...$draft, 'payment_plan' => $this->plan([3333, 3333, 3334], ['akkoord', 'akkoord', 'oplevering'])]);
        $this->postJson("/api/quotes/{$id}/status", ['status' => 'akkoord'])->assertOk();
        $this->postJson("/api/quotes/{$id}/instalments/{$this->rows($id)[2]->id}/invoice")->assertCreated();
        $quote = Quote::query()->findOrFail($id);
        $this->assertSame(3, Invoice::query()->where('quote_id', $id)->count());
        $this->assertSame($quote->total_cents, (int) Invoice::query()->where('quote_id', $id)->sum('total_cents'));
        $this->assertSame($quote->vat_cents, (int) Invoice::query()->where('quote_id', $id)->sum('vat_cents'));
    }

    /**
     * The final invoice is in prices excl. VAT, so with 21% some totals do not exist (€ 67,73 is one). An instalment then
     * moves a cent, so all invoices together are the quote.
     *
     * @param  list<int>  $prices
     * @param  list<int>  $rates
     */
    #[DataProvider('awkwardTotals')]
    public function test_the_invoices_together_are_the_quote_to_the_cent(array $prices, array $rates): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $lines = array_map(static fn (int $price, int $rate): array => ['description' => 'Regel', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => $price, 'vat_rate' => $rate, 'section' => 'materiaal'], $prices, $rates);
        $id = $this->id([...$this->draft(), 'lines' => $lines, 'payment_plan' => $this->plan()]);
        $this->postJson("/api/quotes/{$id}/status", ['status' => 'akkoord'])->assertOk();
        $rows = $this->rows($id);
        $second = $this->postJson("/api/quotes/{$id}/instalments/{$rows[1]->id}/invoice")->assertCreated()->json('invoice_id');
        $this->assertIsString($second);
        $this->postJson("/api/invoices/{$second}/finalize")->assertOk();
        $this->postJson("/api/quotes/{$id}/instalments/{$rows[2]->id}/invoice")->assertCreated();

        $total = Quote::query()->findOrFail($id)->total_cents;
        $invoices = Invoice::query()->where('quote_id', $id)->orderBy('id')->pluck('total_cents')->all();
        $this->assertCount(3, $invoices);
        $this->assertSame($total, array_sum($invoices));
        $this->assertEqualsWithDelta(InstalmentPlans::amounts($total, [4000, 2500, 3500]), $invoices, 3);
        // The screen shows what was really asked.
        $this->assertSame($invoices, $this->getJson("/api/quotes/{$id}")->json('payment_plan.rows.*.amount_cents'));
    }

    /**
     * @return array<string, array{list<int>, list<int>}>
     */
    public static function awkwardTotals(): array
    {
        return [
            'last one impossible' => [[14900, 1095], [21, 21]], 'other prices' => [[10001], [21]], 'small' => [[337], [21]],
            'two rates' => [[14933, 1097], [21, 9]], 'two rates again' => [[8888, 7777], [9, 21]], 'three rates' => [[5555, 3333, 1111], [21, 9, 0]],
        ];
    }

    public function test_a_plan_changes_after_the_acceptance_but_not_what_is_invoiced(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $without = $this->id($this->draft());
        $this->postJson("/api/quotes/{$without}/status", ['status' => 'akkoord'])->assertOk();
        $this->putJson("/api/quotes/{$without}/instalments", ['method' => 'online', 'rows' => $this->plan()['rows']])->assertConflict()->assertJsonPath('code', 'no_instalments');

        $id = $this->quote($this->plan());
        $rows = array_map(fn (QuoteInstalment $row): array => ['id' => $row->id, 'pct_bp' => $row->pct_bp, 'moment' => $row->moment, 'due_on' => null, 'description' => null, 'events' => $row->events], $this->rows($id));
        $send = fn (array $changed) => $this->putJson("/api/quotes/{$id}/instalments", ['schedule' => null, 'method' => 'online', 'rows' => $changed]);

        $send([['pct_bp' => 3000] + $rows[0], ['pct_bp' => 3500] + $rows[1], $rows[2]])->assertConflict()->assertJsonPath('code', 'instalment_invoiced');
        $send([['pct_bp' => 6500] + $rows[1], $rows[2]])->assertConflict()->assertJsonPath('code', 'instalment_invoiced');
        $send([$rows[0], $rows[1]])->assertUnprocessable();
        $send([$rows[0], ['moment' => 'bestaat-niet'] + $rows[1], $rows[2]])->assertUnprocessable();
        $send([$rows[0], ['pct_bp' => 1000, 'moment' => 'datum', 'due_on' => '2027-02-01'] + $rows[1], ['pct_bp' => 1500, 'moment' => 'datum', 'due_on' => '2027-03-01', 'events' => []], $rows[2]])
            ->assertOk()->assertJsonCount(4, 'data.rows')->assertJsonPath('data.rows.0.id', $rows[0]['id'])->assertJsonPath('data.rows.0.status', 'aangevraagd')
            ->assertJsonPath('data.rows.1.due_on', '2027-02-01')->assertJsonPath('data.method', 'online');

        // Another organisation-wide rule: once the final invoice is there, the plan is closed.
        $this->postJson("/api/quotes/{$id}/invoice")->assertCreated();
        $this->getJson("/api/quotes/{$id}/instalments")->assertJsonPath('data.rows.1.status', 'verrekend');
        $send($rows)->assertConflict()->assertJsonPath('code', 'already_invoiced');
    }

    public function test_the_round_follows_the_work_order(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $today = CarbonImmutable::parse('2027-02-01', 'Europe/Amsterdam');
        $id = $this->quote($this->plan());
        $workOrder = $this->workOrder($id, ['planned_date' => '2027-02-10', 'status' => WorkOrder::PLANNED]);
        $round = fn (CarbonImmutable $day): array => app(InstalmentRound::class)->run($day);

        $this->assertSame(['asked' => 0, 'noticed' => 0, 'failed' => 0], $round($today));
        // Seven days ahead one notice to the company, never a second.
        $this->assertSame(['asked' => 0, 'noticed' => 1, 'failed' => 0], $round($today->addDays(2)));
        $this->assertSame(['asked' => 0, 'noticed' => 0, 'failed' => 0], $round($today->addDays(3)));
        $this->assertSame(['asked' => 1, 'noticed' => 0, 'failed' => 0], $round($today->addDays(9)));
        $second = Invoice::query()->where('quote_id', $id)->where('status', Invoice::DRAFT)->sole();
        $this->assertSame(3252, $second->total_cents);

        // Done while that draft is open: the final invoice waits for it, and comes by itself after it.
        $workOrder->forceFill(['status' => WorkOrder::DONE])->save();
        $this->assertSame(['asked' => 0, 'noticed' => 0, 'failed' => 0], $round($today->addDays(10)));
        $this->postJson("/api/invoices/{$second->id}/finalize")->assertOk();
        $this->assertSame(['asked' => 1, 'noticed' => 0, 'failed' => 0], $round($today->addDays(10)));
        $this->assertSame(self::TOTAL, (int) Invoice::query()->where('quote_id', $id)->sum('total_cents'));
        $final = Invoice::query()->where('quote_id', $id)->whereNull('deposit')->sole();
        $this->assertSame($workOrder->id, $final->work_order_id);

        // Someone removes the draft: it does not come back by itself.
        $this->deleteJson("/api/invoices/{$final->id}")->assertSuccessful();
        $this->assertSame(['asked' => 0, 'noticed' => 0, 'failed' => 0], $round($today->addDays(11)));
        $this->getJson("/api/quotes/{$id}")->assertJsonPath('payment_plan.rows.2.status', 'aan_de_beurt')->assertJsonPath('payment_plan.rows.2.can_request', true);
    }

    public function test_finishing_the_work_order_makes_no_final_invoice_while_a_later_instalment_is_open(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->quote($this->plan([5000, 5000], ['akkoord', 'datum'], '2027-03-01'));
        $workOrder = $this->workOrder($id, ['status' => WorkOrder::PLANNED]);
        $this->putJson("/api/workorders/{$workOrder->id}", ['status' => WorkOrder::DONE])->assertOk();
        $this->assertSame(1, Invoice::query()->where('quote_id', $id)->count());

        // On the date the job is done, so the last instalment is the final invoice.
        app(InstalmentRound::class)->run(CarbonImmutable::parse('2027-03-01', 'Europe/Amsterdam'));
        $final = Invoice::query()->where('quote_id', $id)->whereNull('deposit')->sole();
        $this->assertSame(self::TOTAL - 6504, $final->total_cents);
    }

    public function test_a_removed_draft_of_the_last_instalment_does_not_hold_back_the_final_invoice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->quote($this->plan([5000, 5000], ['akkoord', 'start_werk']));
        $workOrder = $this->workOrder($id, ['status' => WorkOrder::BUSY]);
        app(InstalmentRound::class)->run();
        $this->deleteJson('/api/invoices/'.Invoice::query()->where('quote_id', $id)->where('status', Invoice::DRAFT)->sole()->id)->assertSuccessful();

        $this->putJson("/api/workorders/{$workOrder->id}", ['status' => WorkOrder::DONE])->assertOk();
        $this->assertSame(self::TOTAL - 6504, Invoice::query()->where('quote_id', $id)->whereNull('deposit')->sole()->total_cents);
    }

    public function test_paid_in_full_up_front_leaves_a_final_invoice_of_zero(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->quote($this->plan([10000]));
        $this->assertSame(self::TOTAL, Invoice::query()->where('quote_id', $id)->sole()->total_cents);
        $final = $this->postJson("/api/quotes/{$id}/invoice")->assertCreated()->json('invoice_id');
        $this->assertIsString($final);
        $this->getJson("/api/invoices/{$final}")->assertJsonPath('total_cents', 0);
        $this->getJson("/api/quotes/{$id}")->assertJsonPath('payment_plan.rows.0.status', 'aangevraagd');
    }

    public function test_an_instalment_reminder_goes_out_once_with_its_own_text(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['betalingsherinneringen' => true]);
        app(MailTexts::class)->save('instalment_reminder_installatie', 'Nog open: {termijn}', 'Factuur {factuur}: {bedrag}');
        $id = $this->quote($this->plan([4000, 6000], ['akkoord', 'oplevering'], null, 3));
        $invoice = Invoice::query()->where('quote_id', $id)->sole();
        $due = CarbonImmutable::parse($invoice->due_date->toDateString(), 'Europe/Amsterdam');
        $reminders = app(PaymentReminders::class);

        $this->assertSame(['sent' => 0, 'skipped' => 0], $reminders->instalments($due->addDays(2)));
        $this->assertSame(['sent' => 1, 'skipped' => 0], $reminders->instalments($due->addDays(3)));
        $this->assertSame(['sent' => 0, 'skipped' => 0], $reminders->instalments($due->addDays(4)));
        Mail::assertQueued(PaymentReminderMail::class, static fn (PaymentReminderMail $mail): bool => $mail->mailSubject === 'Nog open: termijn 1 van 2' && str_contains($mail->text, (string) $invoice->number));

        // The general first step stays out of it; the letter after it does not.
        InvoiceReminder::query()->delete();
        $this->assertSame(['sent' => 0, 'skipped' => 0], $reminders->run($due->addDays(10)));
        $this->assertSame(['sent' => 1, 'skipped' => 0], $reminders->run($due->addDays(21)));
        $this->assertSame(['aanmaning'], InvoiceReminder::query()->pluck('step_key')->all());
    }

    public function test_a_copy_asks_for_a_new_date_instead_of_keeping_the_old_one(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id([...$this->draft(), 'payment_plan' => $this->plan([4000, 6000], ['akkoord', 'datum'], '2026-04-01')]);

        $copy = $this->postJson("/api/quotes/{$id}/copy")->assertCreated()->assertJsonPath('payment_plan.rows.1.due_on', null)->json('id');
        $this->assertIsString($copy);
        $this->postJson("/api/quotes/{$copy}/status", ['status' => 'verzonden'])->assertUnprocessable()->assertJsonPath('code', 'instalment_date_missing');
        $this->assertSame('2026-04-01', $this->rows($id)[1]->due_on?->toDateString());
    }

    public function test_a_quote_goes_out_only_when_every_instalment_on_a_date_has_one(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        config(['app.url' => 'https://hub.example.test']);
        $undated = [...$this->draft(), 'payment_plan' => $this->plan([4000, 6000], ['akkoord', 'datum'])];
        // The default schedule of a new draft cannot hold a date.
        $id = $this->id($undated);
        foreach (['verzonden', 'akkoord'] as $status) {
            $this->postJson("/api/quotes/{$id}/status", ['status' => $status])->assertUnprocessable()->assertJsonPath('code', 'instalment_date_missing');
        }
        try {
            app(QuoteFlow::class)->share(app(QuoteBook::class)->fresh($id));
            $this->fail('A quote without the date was shared.');
        } catch (QuoteRefused $refused) {
            $this->assertSame('instalment_date_missing', $refused->reason);
        }
        $this->assertSame(Quote::DRAFT, app(QuoteBook::class)->fresh($id)->status);

        $dated = [...$this->draft(), 'payment_plan' => $this->plan([4000, 6000], ['akkoord', 'datum'], '2027-03-01')];
        $this->putJson("/api/quotes/{$id}", $dated)->assertOk();
        $this->postJson("/api/quotes/{$id}/status", ['status' => 'verzonden'])->assertOk();
        // The customer has it now: the date cannot disappear any more.
        $this->putJson("/api/quotes/{$id}", $undated)->assertUnprocessable();
        $this->assertSame('2027-03-01', $this->rows($id)[1]->due_on?->toDateString());
        $this->postJson("/api/quotes/{$id}/status", ['status' => 'akkoord'])->assertOk();
    }

    public function test_mail_and_qr_code_of_a_partly_credited_instalment_ask_what_is_left(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(InvoiceSettings::class)->saveProfile(['company_name' => 'AquaTech Service', 'iban' => 'NL91ABNA0417164300', 'email' => 'info@example.nl']);
        $invoice = Invoice::query()->where('quote_id', $this->quote($this->plan([4000, 6000], ['akkoord', 'oplevering'])))->sole();
        $lifecycle = app(InvoiceLifecycle::class);
        $credit = $lifecycle->creditPart($invoice, static fn (array $open): array => array_map(static fn (array $entry): int => intdiv($entry['whole'], 2), $open), [], 'Test', null);
        $this->assertNotNull($credit);
        $lifecycle->finalize($credit, null);
        $left = app(InvoicePayments::class)->outstanding($invoice->refresh());
        $this->assertLessThan($invoice->total_cents, $left);

        $text = app(InvoiceSender::class)->draft($invoice)['text'];
        $this->assertStringContainsString(InvoiceSender::amount($left, 'nl'), $text);
        $this->assertStringNotContainsString(InvoiceSender::amount($invoice->total_cents, 'nl'), $text);
        $this->assertStringContainsString('QR-code', $text);
        // The code in the PDF is the one for that amount: the same number of dark squares.
        preg_match_all('/stream\n(.*?)\nendstream/s', app(InvoicePdf::class)->render($invoice), $streams);
        $dark = array_sum(array_map(static fn (string $stream): int => substr_count((string) @gzuncompress($stream), ' 2.2 2.2 re f'), $streams[1]));
        $squares = static fn (int $cents): int => array_sum(array_map(static fn (array $row): int => count(array_filter($row)), EpcQr::matrix((string) EpcQr::payload('AquaTech Service', 'NL91ABNA0417164300', '', $cents, (string) $invoice->number))));
        $this->assertSame($squares($left), $dark);
        $this->assertNotSame($squares($invoice->total_cents), $dark);
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function quote(array $plan): string
    {
        $id = $this->id([...$this->draft(), 'payment_plan' => $plan]);
        $this->postJson("/api/quotes/{$id}/status", ['status' => 'akkoord'])->assertOk();

        return $id;
    }

    /**
     * @param  array<string, mixed>  $draft
     */
    private function id(array $draft): string
    {
        $id = $this->postJson('/api/quotes', $draft)->assertCreated()->json('id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * @return list<QuoteInstalment>
     */
    private function rows(string $quoteId): array
    {
        return QuoteInstalment::ofQuote($quoteId);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function workOrder(string $quoteId, array $fields): WorkOrder
    {
        // The acceptance made it.
        $workOrder = WorkOrder::query()->where('quote_id', $quoteId)->sole();
        $workOrder->forceFill($fields)->save();

        return $workOrder;
    }

    /**
     * @param  list<int>  $percentages
     * @param  list<string>  $moments
     * @return array{schedule: string, method: string, rows: list<array{pct_bp: int, moment: string, due_on: string|null, description: string|null, events: list<array{type: string, days: int}>}>}
     */
    private function plan(array $percentages = [4000, 2500, 3500], array $moments = ['akkoord', 'start_werk', 'oplevering'], ?string $date = null, int $reminder = 7): array
    {
        $rows = [];
        foreach ($percentages as $index => $percentage) {
            $moment = $moments[$index];
            $rows[] = [
                'pct_bp' => $percentage, 'moment' => $moment, 'due_on' => $moment === PaymentSchedules::ON_DATE ? $date : null, 'description' => null,
                'events' => [...($moment === 'akkoord' ? [['type' => 'mail', 'days' => 0]] : []), ...($moment === 'start_werk' ? [['type' => 'notice', 'days' => 7]] : []), ['type' => 'reminder', 'days' => $reminder]],
            ];
        }

        return ['schedule' => 'Test', 'method' => 'overschrijving', 'rows' => $rows];
    }

    /**
     * @return array{moments: list<array{key: string, name: string}>, schedules: list<array{key: string, name: string, rows: list<array{pct_bp: int, moment: string, events: list<array{type: string, days: int}>}>}>, defaults: array{handel: null, installatie: string}, material_days: int}
     */
    private function schedules(): array
    {
        return [
            'moments' => [['key' => 'keuring', 'name' => 'Na keuring']],
            'schedules' => [['key' => 'eigen', 'name' => 'Eigen schema', 'rows' => [
                ['pct_bp' => 5000, 'moment' => 'akkoord', 'events' => [['type' => 'mail', 'days' => 0]]],
                ['pct_bp' => 5000, 'moment' => 'keuring', 'events' => []],
            ]]],
            'defaults' => ['handel' => null, 'installatie' => 'eigen'], 'material_days' => 5,
        ];
    }

    /**
     * @return array{kind: string, title: string, customer: array<string, string>, lines: list<array<string, mixed>>}
     */
    private function draft(): array
    {
        return [
            'kind' => 'installatie',
            'title' => 'Beregening achtertuin',
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [
                ['description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal'],
                ['description' => 'Aanleg', 'quantity' => '1,5', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
            ],
        ];
    }
}
