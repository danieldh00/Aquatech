<?php

namespace Tests\Feature\Domains\Dashboard;

use App\Domains\Articles\Article;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceMail;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Purchasing\Mail\PurchaseOrderMail;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteMail;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\Orders\OrderConfirmationMail;
use App\Domains\Webshop\Orders\OrderNoticeMail;
use App\Domains\WorkOrders\Mail\AppointmentMail;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Mails that never left are open tasks with "Opnieuw versturen" (Melding: TAK-0540).
 */
final class FailedMailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'info@example.nl']);
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        app(Settings::class)->set('appPublicUrl', 'https://app.test/');
        app(InvoiceSettings::class)->saveProfile(['company_name' => 'AquaTech Service', 'iban' => 'NL00BANK0123456789', 'email' => 'info@example.nl']);
        app(Modules::class)->update(['webshop' => true, 'facturen' => true, 'offertes' => true, 'voorraad' => true, 'werkorders' => true, 'planning' => true]);
        Mail::fake();
    }

    public function test_an_undelivered_invoice_is_a_task_until_it_is_sent_again(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->invoice();
        $this->assertSame([], $this->mailTasks());

        (new InvoiceMail($id, 'Factuur', 'Tekst'))->failed(null);
        $tasks = $this->mailTasks();
        $this->assertSame(['mail-factuur'], array_keys($tasks));
        $this->assertSame([['label' => 'F2026-0001 · Jan Tuin', 'meta' => 'De mail kon niet worden verstuurd', 'route' => '/facturen/'.$id, 'resend' => 'factuur/'.$id, 'to' => 'klant@example.nl']], $tasks['mail-factuur']);

        $this->postJson("/api/tasks/mail/factuur/{$id}")->assertNoContent();
        Mail::assertQueued(InvoiceMail::class, static fn (InvoiceMail $mail): bool => $mail->hasTo('klant@example.nl'));
        $this->assertSame([], $this->mailTasks());
        $this->assertNotNull(Invoice::query()->findOrFail($id)->sent_at);
        // A second click finds nothing left to send.
        $this->postJson("/api/tasks/mail/factuur/{$id}")->assertNotFound();
        Mail::assertQueued(InvoiceMail::class, 1);
    }

    public function test_a_refusal_keeps_the_task(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->invoice(['sent_to' => null, 'customer' => ['name' => 'Jan Tuin']]);
        (new InvoiceMail($id, 'Factuur', 'Tekst'))->failed(null);
        $this->postJson("/api/tasks/mail/factuur/{$id}")->assertConflict()->assertJsonPath('code', 'no_address');
        $this->assertArrayHasKey('mail-factuur', $this->mailTasks());

        config(['services.microsoft_graph.client_secret' => '']);
        $this->postJson("/api/tasks/mail/factuur/{$id}")->assertConflict()->assertJsonPath('code', 'mail_not_configured');
        Mail::assertNothingQueued();
    }

    public function test_an_order_confirmation_reports_its_failure_and_clears_it_when_one_leaves(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order('WEB-2026-0001');
        $this->order('WEB-2026-0002');
        $mail = new OrderConfirmationMail('WEB-2026-0001', false, 'Bevestiging', ['Tekst']);
        $mail->failed(null);
        $this->assertSame(['WEB-2026-0001 · Jan Jansen'], array_column($this->mailTasks()['mail-bestelling'], 'label'));

        $this->postJson("/api/tasks/mail/bestelling/{$id}")->assertNoContent();
        Mail::assertQueued(OrderConfirmationMail::class, static fn (OrderConfirmationMail $sent): bool => $sent->number === 'WEB-2026-0001' && $sent->hasTo('jan@example.com'));
        Mail::assertNotQueued(OrderNoticeMail::class);
        $this->assertSame([], $this->mailTasks());

        $mail->failed(null);
        $deposit = $this->invoice(['sent_at' => null, 'sent_to' => null]);
        config(['mail.default' => 'array']);
        (new OrderConfirmationMail('WEB-2026-0001', false, 'Bevestiging', ['Tekst'], depositInvoiceIds: [$deposit]))->to('jan@example.com')->send(new MailManager($this->app));
        $this->assertSame([], $this->mailTasks());
        $invoice = Invoice::query()->findOrFail($deposit);
        $this->assertNotNull($invoice->sent_at, 'the customer has the invoice that was attached');
        $this->assertSame('jan@example.com', $invoice->sent_to);
    }

    public function test_a_confirmation_that_could_not_be_queued_stays_a_task(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order('WEB-2026-0001');
        (new OrderConfirmationMail('WEB-2026-0001', false, 'Bevestiging', ['Tekst']))->failed(null);
        Mail::shouldReceive('to')->andThrow(new RuntimeException('queue down'));

        $this->postJson("/api/tasks/mail/bestelling/{$id}")->assertServiceUnavailable()->assertJsonPath('code', 'confirmation_failed');
        $this->assertArrayHasKey('mail-bestelling', $this->mailTasks());
        $this->assertDatabaseMissing('audit_log', ['event' => 'mail_opnieuw_verstuurd']);
    }

    public function test_the_task_names_the_address_a_new_mail_goes_to(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        // Sent to A before, then to B, which failed: the invoice falls back to A, and so does a new mail.
        $id = $this->invoice(['sent_to' => 'b@example.nl']);
        (new InvoiceMail($id, 'Factuur', 'Tekst', now()->subDay()->getTimestamp(), 'a@example.nl'))->failed(null);
        $this->assertSame(['a@example.nl'], array_column($this->mailTasks()['mail-factuur'], 'to'));
        $this->postJson("/api/tasks/mail/factuur/{$id}")->assertNoContent();
        Mail::assertQueued(InvoiceMail::class, static fn (InvoiceMail $mail): bool => $mail->hasTo('a@example.nl'));
    }

    public function test_an_appointment_and_a_purchase_order_can_be_sent_again(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $workOrder = new WorkOrder;
        $workOrder->forceFill([
            'number' => 'WO2026-0001', 'title' => 'Aanleg', 'customer' => ['name' => 'Jan Tuin', 'email' => 'jan@example.nl'], 'customer_name' => 'Jan Tuin', 'address' => 'Straat 1', 'data' => (object) [],
            'status' => 'gepland', 'planned_date' => now()->addWeek()->toDateString(), 'sent_at' => now(), 'sent_to' => 'jan@example.nl, partner@example.nl',
        ])->save();
        (new AppointmentMail('Afspraak', 'Tekst', 'Bekijken', 'https://app.test/', '', $workOrder->id))->failed(null);
        $this->assertNull($workOrder->refresh()->sent_at);

        $order = new PurchaseOrder;
        $order->forceFill([
            'number' => 'IO2026-0001', 'supplier_id' => Supplier::query()->create(['name' => 'Leverancier', 'email' => 'orders@example.nl'])->id, 'status' => PurchaseOrder::ORDERED,
            'mail_sent_at' => now(), 'mail_sent_to' => 'orders@example.nl',
        ])->save();
        $article = new Article;
        $article->forceFill(['code' => 'A1', 'name' => 'Artikel'])->save();
        DB::table('purchase_order_lines')->insert(['id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'order_id' => $order->id, 'article_id' => $article->id, 'code' => 'A1', 'name' => 'Artikel', 'quantity' => 1]);
        (new PurchaseOrderMail($order->id, 'Bestelling', 'Tekst'))->failed(null);
        $this->assertSame(['mail-inkooporder', 'mail-werkorder'], array_keys($this->mailTasks()));

        $this->postJson("/api/tasks/mail/werkorder/{$workOrder->id}")->assertNoContent();
        Mail::assertQueued(AppointmentMail::class, static fn (AppointmentMail $mail): bool => $mail->hasTo('jan@example.nl') && $mail->hasTo('partner@example.nl'));
        $this->postJson("/api/tasks/mail/inkooporder/{$order->id}")->assertNoContent();
        Mail::assertQueued(PurchaseOrderMail::class, 1);
        $this->assertSame([], $this->mailTasks());
    }

    public function test_a_quote_is_only_for_who_may_see_and_send_it(): void
    {
        $owner = User::factory()->admin()->create();
        $this->actingAs($owner);
        $quote = new Quote;
        $quote->forceFill([
            'number' => 'T2026-0001', 'status' => 'verzonden', 'owner_id' => $owner->id, 'customer' => ['name' => 'Klant', 'email' => 'klant@example.nl'], 'customer_name' => 'Klant',
            'quote_date' => now()->toDateString(), 'valid_until' => now()->addMonth()->toDateString(), 'vat_breakdown' => [], 'sent_at' => now(), 'sent_to' => 'klant@example.nl',
        ])->save();
        DB::table('quote_lines')->insert(['id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'quote_id' => $quote->id, 'line_key' => 'r1', 'position' => 1, 'quantity_hundredths' => 100, 'unit_price_cents' => 100, 'amount_cents' => 100, 'vat_rate' => 21, 'description' => 'Aanleg']);
        (new QuoteMail($quote->id, 'Offerte', 'Tekst'))->failed(null);
        $this->assertArrayHasKey('mail-offerte', $this->mailTasks());

        $url = "/api/tasks/mail/offerte/{$quote->id}";
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->assertSame([], $this->mailTasks());
        $this->assertContains($this->postJson($url)->status(), [403, 404]);
        Mail::assertNothingQueued();

        $this->actingAs($owner);
        $this->postJson("/api/tasks/mail/onbekend/{$quote->id}")->assertNotFound();
        $this->postJson($url)->assertNoContent();
        Mail::assertQueued(QuoteMail::class, static fn (QuoteMail $mail): bool => $mail->hasTo('klant@example.nl'));

        $this->app->make('auth')->forgetGuards();
        $this->postJson($url)->assertUnauthorized();
    }

    /**
     * The mail tasks of the signed-in user: key => lines.
     *
     * @phpstan-impure
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function mailTasks(): array
    {
        /** @var list<array{key: string, items: list<array<string, mixed>>}> $tasks */
        $tasks = $this->getJson('/api/tasks')->assertOk()->json('tasks');

        return array_column(array_filter($tasks, static fn (array $task): bool => str_starts_with($task['key'], 'mail-')), 'items', 'key');
    }

    /** @param  array<string, mixed>  $extra */
    private function invoice(array $extra = []): string
    {
        $invoice = new Invoice;
        $invoice->forceFill([
            'number' => 'F2026-0001', 'kind' => 'factuur', 'status' => 'definitief', 'customer_name' => 'Jan Tuin', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.nl'],
            'invoice_date' => '2026-12-01', 'due_date' => '2026-12-15', 'vat_breakdown' => [], 'total_cents' => 12100, 'sent_at' => now(), 'sent_to' => 'klant@example.nl', ...$extra,
        ])->save();

        return $invoice->id;
    }

    private function order(string $number): string
    {
        $id = (string) Str::uuid();
        DB::table('web_orders')->insert([
            'id' => $id, 'tenant_id' => app(Tenancy::class)->id(), 'number' => $number, 'customer_group' => 'particulier', 'status' => 'nieuw',
            'payment_method' => 'rekening', 'name' => 'Jan Jansen', 'email' => 'jan@example.com', 'address' => '{}', 'shipping_method' => 'dpd',
            'prices_excl' => false, 'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }
}
