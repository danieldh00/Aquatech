<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Dashboard\KpiCatalog;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Domains\Invoices\InvoiceSender;
use App\Domains\Klanten\Customer;
use App\Domains\Mcp\McpLookups;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One rule for "Openstaand" (OpenAmount, ADR 0119): a credit note lowers its own invoice only, everywhere the same.
 */
final class OpenAmountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_a_credit_note_lowers_only_its_own_invoice_in_every_overview(): void
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jan Tuin', 'email' => 'klant@example.com'])->save();
        // Paid, and then a piece came back: that credit note says nothing about what others still have to pay.
        $paid = $this->finalInvoice($customer);
        $this->postJson('/api/invoices/'.$paid->id.'/paid', ['paid' => true])->assertOk();
        $this->creditPart($paid, 3);
        $open = $this->finalInvoice($customer);
        $this->creditPart($open, 9);
        $this->creditPart($this->finalInvoice($customer), 10);

        // 121,00 with 108,90 credited is all that is left, and it is past its due date.
        $this->getJson('/api/invoices')->assertOk()->assertJsonPath('open_cents', 1210)
            ->assertJsonPath('stats.open_cents', 1210)->assertJsonPath('stats.open_count', 1)
            ->assertJsonPath('stats.overdue_cents', 1210)->assertJsonPath('stats.overdue_count', 1);
        $this->getJson('/api/invoices?status=te_laat')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('open_cents', 1210);
        $this->getJson('/api/debtors')->assertOk()->assertJsonPath('data.0.open_cents', 1210);

        $this->putJson('/api/admin/dashboard-kpis', ['items' => array_map(static fn ($kpi): array => ['key' => $kpi->key, 'enabled' => in_array($kpi->key, ['openstaand', 'vervallen'], true)], KpiCatalog::all()), 'period' => 'maand'])->assertOk();
        $this->getJson('/api/kpis')->assertOk()->assertJsonPath('kpis.0.value', 1210)->assertJsonPath('kpis.0.detail', '1 open factuur (incl. btw)')
            ->assertJsonPath('kpis.1.value', 1)->assertJsonPath('kpis.1.detail', '€ 12,10 voorbij de vervaldatum');

        $lookups = app(McpLookups::class);
        $all = $lookups->openInvoices(true, 5);
        $this->assertSame([12.1, 12.1, 1], [$all['totaalOpenstaand'], $all['totaalTeLaat'], data_get($all, 'debiteuren.0.aantalFacturen')]);
        $this->assertSame([$open->number, 121.0, 12.1], [data_get($all, 'debiteuren.0.facturen.0.nummer'), data_get($all, 'debiteuren.0.facturen.0.bedragInclBtw'), data_get($all, 'debiteuren.0.facturen.0.openstaand')]);
        $balance = $lookups->customerBalance($customer->id);
        $this->assertSame([12.1, 12.1, 1], [$balance['openstaand'], $balance['teLaat'], $balance['aantalFacturen']]);
        $this->assertSame([12.1], array_column($lookups->openInvoiceRows(10)['rows'], 'openstaand'));
        $this->assertEquals(0, data_get($lookups->invoiceStatus((string) $paid->number), 'openstaand'));
    }

    public function test_the_invoice_mail_asks_what_is_left(): void
    {
        $sender = app(InvoiceSender::class);
        $invoice = $this->finalInvoice(null);
        $this->assertStringNotContainsString('gecrediteerd', $sender->draft($invoice)['text']);

        $this->creditPart($invoice, 9);
        $text = str_replace("\u{00A0}", ' ', $sender->draft($invoice->refresh())['text']);
        $this->assertStringContainsString('Van deze factuur is € 108,90 gecrediteerd. U hoeft nog € 12,10 te betalen.', $text);

        $this->creditPart($invoice, 1);
        $text = $sender->draft($invoice->refresh())['text'];
        $this->assertStringContainsString('Voor deze factuur hoeft u niets meer te betalen.', $text);
        $this->assertStringNotContainsString('U hoeft nog', $text);
    }

    /** Ten pieces of 10,00 excl. VAT, dated long ago. */
    private function finalInvoice(?Customer $customer): Invoice
    {
        $id = $this->postJson('/api/invoices', [
            'customer_id' => $customer?->id, 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'], 'invoice_date' => '2026-01-05', 'payment_days' => 14,
            'lines' => [['description' => 'Sproeier', 'quantity' => '10', 'unit_price_cents' => 1000, 'vat_rate' => 21]],
        ])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();

        return Invoice::query()->findOrFail($id);
    }

    private function creditPart(Invoice $invoice, int $pieces): void
    {
        $lifecycle = app(InvoiceLifecycle::class);
        $credit = $lifecycle->creditPart($invoice, static fn (array $open): array => array_map(static fn (): int => $pieces * 100, $open), [], 'Test', null);
        $this->assertNotNull($credit);
        $lifecycle->finalize($credit, null);
    }
}
