<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\Payments\InvoicePayment;
use App\Domains\Invoices\Payments\InvoicePaymentGateway;
use App\Domains\Invoices\Payments\InvoicePayments;
use App\Domains\Invoices\Payments\ProviderInvoicePayment;
use App\Domains\Klanten\Customer;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Domains\Team\Http\RejectCustomerAccount;
use App\Domains\Webshop\PaymentOptions;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Online payment of an invoice (ADR 0053): pay link in the mail, webhook, portal button, credit notes in between and
 * putting an online payment back to open by hand.
 */
final class InvoicePaymentsTest extends TestCase
{
    use RefreshDatabase;

    private FakeInvoiceGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        // Customers no longer reach the app API (TAK-0170, RejectCustomerAccountTest); the portal code stays and keeps
        // its own tests, so it can come back without surprises.
        $this->withoutMiddleware(RejectCustomerAccount::class);
        $this->gateway = new FakeInvoiceGateway;
        $this->app->instance(InvoicePaymentGateway::class, $this->gateway);
        app(Settings::class)->set('appPublicUrl', 'https://aquatech.test/');
    }

    public function test_pay_link_in_the_mail_goes_to_mollie_and_the_webhook_marks_the_invoice_paid(): void
    {
        $id = $this->finalInvoice();
        $text = $this->getJson('/api/invoices/'.$id.'/mail')->assertOk()->json('text');
        $this->assertIsString($text);
        $this->assertSame(1, preg_match('#https://aquatech\.test(/api/public/invoices/'.$id.'/pay/[A-Za-z0-9_-]{32})#', $text, $match), $text);
        $this->assertStringContainsString('U kunt deze factuur ook direct online betalen', $text);
        $link = $match[1];

        $this->get($link)->assertRedirect('https://mollie.test/tr_test1')->assertHeader('Referrer-Policy', 'no-referrer');
        // The same open payment again: never a second one.
        $this->get($link)->assertRedirect('https://mollie.test/tr_test1');
        $this->assertSame(1, InvoicePayment::query()->count());
        $this->get($link.'?teruggekeerd=1')->assertOk()->assertSee('nog niet bevestigd');

        $this->gateway->pay('tr_test1');
        $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_test1'])->assertOk();
        $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_test1'])->assertOk();

        $this->getJson('/api/invoices/'.$id)->assertOk()->assertJsonPath('status', 'betaald')->assertJsonPath('paid_via', 'online')
            ->assertJsonPath('online_payments.0.status', 'betaald')->assertJsonPath('online_payments.0.method', 'ideal');
        $this->assertSame(1, DB::table('audit_log')->where('event', 'factuur_betaald_online')->count());
        $this->get($link.'?teruggekeerd=1')->assertOk()->assertSee('Bedankt, uw betaling is ontvangen');
        $this->get($link)->assertOk()->assertSee('al betaald');
        // Paid: the mail has no pay link any more.
        $this->assertStringNotContainsString('/pay/', $this->mailText($id));
    }

    public function test_a_wrong_or_expired_link_and_a_foreign_payment_do_nothing(): void
    {
        $id = $this->finalInvoice();
        $link = $this->link($id);
        $this->get('/api/public/invoices/'.$id.'/pay/'.str_repeat('a', 32))->assertNotFound();
        $this->get('/api/public/invoices/'.(string) Str::uuid().'/pay/'.substr($link, -32))->assertNotFound();

        // A payment Mollie knows but that is not ours, and one of another invoice: ignored.
        $other = $this->finalInvoice();
        $this->get($this->link($other))->assertRedirect();
        $this->gateway->pay('tr_test1');
        $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_test1'])->assertOk();
        $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_onbekend'])->assertOk();
        $this->assertSame('definitief', Invoice::query()->whereKey($id)->value('status'));

        $this->travelTo(now()->addDays(200));
        $this->get($link)->assertStatus(410)->assertSee('verlopen');
    }

    public function test_a_partial_credit_cancels_the_running_payment_and_asks_the_rest(): void
    {
        $id = $this->finalInvoice();
        $link = $this->link($id);
        $this->get($link)->assertRedirect('https://mollie.test/tr_test1');

        // Credit half of it (5000 excl, 6050 incl): the old payment of 12100 is cancelled.
        $credit = $this->postJson('/api/invoices/'.$id.'/credit')->assertCreated()->json('id');
        $this->assertIsString($credit);
        $this->putJson('/api/invoices/'.$credit, [
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'],
            'lines' => [['description' => 'Sproeier', 'quantity' => '-0,5', 'unit_price_cents' => 10000, 'vat_rate' => 21]],
        ])->assertOk();
        $this->postJson('/api/invoices/'.$credit.'/finalize')->assertOk();

        $this->get($link)->assertRedirect('https://mollie.test/tr_test2');
        $this->assertSame(['tr_test1'], $this->gateway->cancelled);
        $this->assertSame(6050, InvoicePayment::query()->where('provider_id', 'tr_test2')->value('amount_cents'));
        $this->assertSame('mislukt', InvoicePayment::query()->where('provider_id', 'tr_test1')->value('status'));
    }

    public function test_paid_after_a_full_credit_stays_open_and_is_reported(): void
    {
        $id = $this->finalInvoice();
        $this->get($this->link($id))->assertRedirect();
        $credit = $this->postJson('/api/invoices/'.$id.'/credit')->assertCreated()->json('id');
        $this->assertIsString($credit);
        $this->postJson('/api/invoices/'.$credit.'/finalize')->assertOk();

        $this->gateway->pay('tr_test1');
        $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_test1'])->assertOk();
        $this->assertSame('definitief', Invoice::query()->whereKey($id)->value('status'));
        $this->assertSame('betaald', InvoicePayment::query()->value('status'));
        $this->assertSame(1, DB::table('audit_log')->where('event', 'factuur_betaald_na_creditering')->count());
    }

    public function test_an_online_payment_on_an_invoice_that_was_already_paid_is_reported_once(): void
    {
        $id = $this->finalInvoice();
        $this->get($this->link($id))->assertRedirect();
        $this->postJson('/api/invoices/'.$id.'/paid', ['paid' => true])->assertOk();

        $this->gateway->pay('tr_test1');
        $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_test1'])->assertOk();
        $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_test1'])->assertOk();
        $this->assertSame('handmatig', Invoice::query()->whereKey($id)->value('paid_via'));
        $this->assertSame(1, DB::table('audit_log')->where('event', 'factuur_dubbel_betaald')->count());
    }

    public function test_back_to_open_by_hand_is_never_undone_by_mollie(): void
    {
        $id = $this->finalInvoice();
        $this->get($this->link($id))->assertRedirect();
        $this->gateway->pay('tr_test1');
        $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_test1'])->assertOk();

        $this->postJson('/api/invoices/'.$id.'/paid', ['paid' => false])->assertConflict()->assertJsonPath('code', 'confirm_required');
        $this->postJson('/api/invoices/'.$id.'/paid', ['paid' => false, 'confirm_online' => true])->assertOk()->assertJsonPath('status', 'definitief');
        $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_test1'])->assertOk();
        $this->getJson('/api/invoices/'.$id)->assertJsonPath('status', 'definitief')->assertJsonPath('online_payments.0.status', 'teruggezet');
    }

    public function test_mollie_down_gives_a_readable_page_and_the_webhook_asks_again(): void
    {
        $id = $this->finalInvoice();
        $link = $this->link($id);
        $this->gateway->down = true;
        $this->get($link)->assertStatus(502)->assertSee('niet bereikbaar');
        $this->gateway->down = false;
        $this->get($link)->assertRedirect();
        $this->gateway->down = true;
        $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_test1'])->assertStatus(503);
    }

    public function test_without_public_address_key_or_module_there_is_no_online_payment(): void
    {
        $id = $this->finalInvoice();
        $link = $this->link($id);

        app(Modules::class)->update(['factuur-online-betalen' => false]);
        $this->assertStringNotContainsString('/pay/', $this->mailText($id));
        $this->get($link)->assertStatus(409)->assertSee('niet mogelijk');

        app(Modules::class)->update(['factuur-online-betalen' => true]);
        $this->gateway->configured = false;
        $this->assertStringNotContainsString('/pay/', $this->mailText($id));
        $this->gateway->configured = true;
        app(Settings::class)->set('appPublicUrl', '');
        $this->assertStringNotContainsString('/pay/', $this->mailText($id));
    }

    public function test_online_payment_switched_off_in_the_shop_gives_no_pay_link(): void
    {
        // Melding: TAK-0127. The old app paid invoices online only while "Online betalen" (Webshop > Betalen) was on.
        $id = $this->finalInvoice();
        $link = $this->link($id);

        app(PaymentOptions::class)->save([...app(PaymentOptions::class)->all(), 'online' => false]);
        $this->assertStringNotContainsString('/pay/', $this->mailText($id));
        $this->assertStringNotContainsString('direct online betalen', $this->mailText($id));
        $this->get($link)->assertStatus(409);
        $this->assertSame(0, InvoicePayment::query()->count());
    }

    public function test_portal_shows_own_invoices_and_starts_the_payment(): void
    {
        $this->getJson('/api/portal/invoices')->assertUnauthorized();
        $customerUser = User::factory()->withRole('klant')->create();
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'user_id' => $customerUser->id])->save();
        $other = new Customer;
        $other->forceFill(['name' => 'Ander'])->save();

        $own = $this->finalInvoice($customer->id);
        $foreign = $this->finalInvoice($other->id);
        $draft = $this->postJson('/api/invoices', [...$this->draft(), 'customer_id' => $customer->id])->json('id');
        $this->assertIsString($draft);

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/portal/invoices')->assertForbidden();

        $this->actingAs($customerUser);
        $this->getJson('/api/portal/invoices')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'invoices')->assertJsonPath('invoices.0.id', $own)->assertJsonPath('invoices.0.payable', true)
            ->assertJsonPath('invoices.0.outstanding_cents', 12100)->assertJsonPath('online', true);
        foreach ([$foreign, $draft, (string) Str::uuid()] as $id) {
            $this->postJson('/api/portal/invoices/'.$id.'/pay')->assertNotFound();
            $this->postJson('/api/portal/invoices/'.$id.'/check')->assertNotFound();
        }
        $this->postJson('/api/portal/invoices/'.$own.'/pay')->assertOk()->assertJsonPath('checkout_url', 'https://mollie.test/tr_test1');
        $this->postJson('/api/portal/invoices/'.$own.'/check')->assertOk()->assertJsonPath('status', 'definitief');
        $this->gateway->pay('tr_test1');
        $this->postJson('/api/portal/invoices/'.$own.'/check')->assertOk()->assertJsonPath('status', 'betaald');
        $this->postJson('/api/portal/invoices/'.$own.'/pay')->assertOk()->assertJsonPath('paid', true);

        // Nothing left to pay after a credit note, while its deposit still has to be given back: no button.
        DB::table('invoices')->where('id', $own)->update(['status' => 'definitief', 'paid_at' => null, 'paid_via' => null]);
        $credit = app(InvoiceBook::class)->create(['customer' => ['name' => 'Jan Tuin'], 'lines' => []], ['kind' => Invoice::CREDIT, 'credit_of_id' => $own]);
        $credit->forceFill(['status' => Invoice::FINAL, 'number' => 'C-TEST', 'number_prefix' => 'C', 'number_year' => 2026, 'number_sequence' => 1, 'total_cents' => -12100])->save();
        $this->getJson('/api/portal/invoices')->assertOk()->assertJsonPath('invoices.0.outstanding_cents', 0)->assertJsonPath('invoices.0.payable', false);

        // An account without a customer card: 404, never an empty list of someone else.
        $this->actingAs(User::factory()->withRole('klant')->create());
        $this->getJson('/api/portal/invoices')->assertNotFound();
    }

    public function test_an_invoice_of_another_organisation_is_not_found(): void
    {
        $id = $this->finalInvoice();
        $link = $this->link($id);
        DB::table('invoices')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->get($link)->assertNotFound();
        $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_test1'])->assertOk();
    }

    public function test_the_old_webhook_address_marks_a_payment_started_in_the_old_app_paid(): void
    {
        // TAK-0124: the old app started the payment (no row here) and Mollie calls its webhook address.
        $id = $this->finalInvoice();
        $other = $this->finalInvoice();
        $this->gateway->external('tr_oud1', $id, 12100, 'paid');
        $this->gateway->external('tr_oud2', $other, 12100, 'paid');

        // A payment of another invoice and one Mollie does not know: nothing happens.
        $this->post('/api/public/invoice-payment/'.$id.'/webhook', ['id' => 'tr_oud2'])->assertOk();
        $this->post('/api/public/invoice-payment/'.$id.'/webhook', ['id' => 'tr_onbekend'])->assertOk();
        $this->assertSame('definitief', Invoice::query()->whereKey($id)->value('status'));
        $this->assertSame(0, InvoicePayment::query()->count());

        $this->post('/api/public/invoice-payment/'.$id.'/webhook', ['id' => 'tr_oud1'])->assertOk();
        $this->post('/api/public/invoice-payment/'.$id.'/webhook', ['id' => 'tr_oud1'])->assertOk();
        $this->getJson('/api/invoices/'.$id)->assertOk()->assertJsonPath('status', 'betaald')->assertJsonPath('paid_via', 'online')
            ->assertJsonPath('online_payments.0.status', 'betaald');
        $this->assertSame(1, InvoicePayment::query()->count());
        $this->assertSame(1, DB::table('audit_log')->where('event', 'factuur_betaald_online')->count());
        $this->post('/api/public/invoice-payment/not-a-uuid/webhook', ['id' => 'tr_oud1'])->assertNotFound();
    }

    public function test_reconcile_catches_up_on_payments_the_webhook_never_reported(): void
    {
        // An attempt started here whose webhook got lost, and a payment of the old app nobody told us about.
        $lost = $this->finalInvoice();
        $this->get($this->link($lost))->assertRedirect('https://mollie.test/tr_test1');
        $this->gateway->pay('tr_test1');
        $old = $this->finalInvoice();
        $this->gateway->external('tr_oud1', $old, 12100, 'paid');
        $open = $this->finalInvoice();
        $this->gateway->external('tr_oud2', $open, 12100);
        // A shop payment and a payment of an unknown invoice in the same Mollie account: left alone.
        $this->gateway->payments['tr_winkel'] = new ProviderInvoicePayment('tr_winkel', 'paid', 5000, null, null);
        $this->gateway->external('tr_vreemd', (string) Str::uuid(), 12100, 'paid');

        $counts = app(InvoicePayments::class)->reconcile(CarbonImmutable::now()->subDays(7));

        $this->assertSame(['checked' => 3, 'adopted' => 2, 'paid' => 2], $counts);
        $this->assertSame('betaald', Invoice::query()->whereKey($lost)->value('status'));
        $this->assertSame('betaald', Invoice::query()->whereKey($old)->value('status'));
        $this->assertSame('definitief', Invoice::query()->whereKey($open)->value('status'));
        $this->assertSame('open', InvoicePayment::query()->where('provider_id', 'tr_oud2')->value('status'));
        $this->assertSame(1, DB::table('audit_log')->where('event', 'factuurbetalingen_afgestemd')->count());

        // Again: nothing new; the open one turns paid once Mollie says so.
        $this->assertSame(['checked' => 1, 'adopted' => 0, 'paid' => 0], app(InvoicePayments::class)->reconcile(CarbonImmutable::now()->subDays(7)));
        $this->gateway->pay('tr_oud2');
        $this->assertSame(['checked' => 1, 'adopted' => 0, 'paid' => 1], app(InvoicePayments::class)->reconcile(CarbonImmutable::now()->subDays(7)));
        $this->assertSame('betaald', Invoice::query()->whereKey($open)->value('status'));
        $this->assertSame(3, DB::table('audit_log')->where('event', 'factuur_betaald_online')->count());
    }

    private function finalInvoice(?string $customerId = null): string
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/invoices', [...$this->draft(), ...($customerId !== null ? ['customer_id' => $customerId] : [])])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();

        return $id;
    }

    private function link(string $id): string
    {
        $found = preg_match('#https://aquatech\.test(/api/public/invoices/[^\s]+)#', $this->mailText($id), $match) === 1 ? $match[1] : null;
        $this->assertNotNull($found);

        return $found;
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(): array
    {
        return [
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'],
            'lines' => [['description' => 'Sproeier', 'quantity' => '1', 'unit_price_cents' => 10000, 'vat_rate' => 21]],
        ];
    }

    private function mailText(string $id): string
    {
        $text = $this->getJson('/api/invoices/'.$id.'/mail')->json('text');
        $this->assertIsString($text);

        return $text;
    }
}
