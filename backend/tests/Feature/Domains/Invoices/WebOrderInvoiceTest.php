<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Orderpick\OrderShipped;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * A paid webshop order gets one final, paid invoice with exactly the totals of the order (ADR 0050).
 */
final class WebOrderInvoiceTest extends TestCase
{
    use RefreshDatabase, WebshopOn;

    public function test_paid_order_gets_one_paid_invoice_with_the_order_totals(): void
    {
        $order = $this->order();

        WebOrderPaid::dispatch($order->id);
        WebOrderPaid::dispatch($order->id);

        $invoices = Invoice::query()->with('lines')->where('web_order_id', $order->id)->get();
        $this->assertCount(1, $invoices);
        $invoice = $invoices->firstOrFail();
        $this->assertSame(Invoice::PAID, $invoice->status);
        $this->assertSame('webshop', $invoice->source);
        $this->assertSame('webshop', $invoice->paid_via);
        $this->assertSame($order->total_incl_cents, $invoice->total_cents);
        $this->assertSame('Webshopbestelling W2026-0001', $invoice->reference);
        $this->assertSame('Tuin BV', $invoice->customer_name);
        $this->assertSame(['Sproeier', 'Druppelslang', 'Verzendkosten (DPD)'], $invoice->lines->pluck('description')->all());
        $this->assertNotNull($invoice->debtor_id);
        $this->assertStringStartsWith('F'.CarbonImmutable::now('Europe/Amsterdam')->format('Y').'-', (string) $invoice->number);
    }

    public function test_unpaid_order_or_setting_off_makes_no_invoice(): void
    {
        $unpaid = $this->order(paid: false);
        $this->assertNull(app(WebOrderInvoicer::class)->invoice($unpaid->id));

        $this->saveSettings(['web_orders' => false]);
        $paid = $this->order(number: 'W2026-0002');
        WebOrderPaid::dispatch($paid->id);
        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_an_order_on_account_is_invoiced_when_it_is_shipped_and_stays_open(): void
    {
        $order = $this->order(paid: false);
        $order->forceFill(['payment_method' => 'rekening', 'pay_status' => null])->save();
        $this->assertNull(app(WebOrderInvoicer::class)->invoice($order->id));

        $order->forceFill(['status' => WebOrder::SHIPPED])->save();
        OrderShipped::dispatch($order->id);
        OrderShipped::dispatch($order->id);

        $invoices = Invoice::query()->where('web_order_id', $order->id)->get();
        $this->assertCount(1, $invoices);
        $invoice = $invoices->firstOrFail();
        $this->assertSame(Invoice::FINAL, $invoice->status);
        $this->assertNull($invoice->paid_at);
        $this->assertSame($order->total_incl_cents, $invoice->total_cents);
    }

    public function test_the_invoice_of_an_order_is_shown_and_made_by_hand_with_the_right_facturen(): void
    {
        $order = $this->order(paid: false);
        $order->forceFill(['payment_method' => 'rekening', 'pay_status' => null])->save();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/webshop/orders/'.$order->id.'/invoice')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/orders/'.$order->id.'/invoice')->assertOk()->assertJsonPath('invoice', null);
        $this->postJson('/api/webshop/orders/'.$order->id.'/invoice')->assertConflict()->assertJsonPath('code', 'invoice_not_possible');

        $order->forceFill(['status' => WebOrder::SHIPPED])->save();
        $this->postJson('/api/webshop/orders/'.$order->id.'/invoice')->assertCreated()->assertJsonPath('invoice.status', 'definitief');
        $this->postJson('/api/webshop/orders/'.$order->id.'/invoice')->assertOk();
        $this->getJson('/api/webshop/orders/'.$order->id.'/invoice')->assertOk()->assertJsonPath('invoice.total_cents', $order->total_incl_cents);
        $this->getJson('/api/webshop/orders/00000000-0000-4000-8000-000000000000/invoice')->assertNotFound();
        $this->assertSame(1, Invoice::query()->where('web_order_id', $order->id)->count());
        DB::table('web_orders')->where('id', $order->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson('/api/webshop/orders/'.$order->id.'/invoice')->assertNotFound();
        $this->postJson('/api/webshop/orders/'.$order->id.'/invoice')->assertNotFound();
    }

    public function test_draft_only_when_finalize_is_off(): void
    {
        $this->saveSettings(['web_orders_finalize' => false]);
        $order = $this->order();

        $invoice = app(WebOrderInvoicer::class)->invoice($order->id);
        $this->assertNotNull($invoice);
        $this->assertSame(Invoice::DRAFT, $invoice->status);
        $this->assertNull($invoice->number);
    }

    /**
     * @param  array<string, bool>  $changes
     */
    private function saveSettings(array $changes): void
    {
        $settings = app(InvoiceSettings::class);
        $settings->save([...$settings->get(), ...$changes]);
    }

    private function order(bool $paid = true, string $number = 'W2026-0001'): WebOrder
    {
        $order = new WebOrder;
        $order->forceFill([
            'number' => $number,
            'customer_group' => 'particulier',
            'status' => 'nieuw',
            'payment_method' => 'online',
            'pay_status' => $paid ? 'betaald' : 'open',
            'name' => 'Jan Tuin',
            'email' => 'jan@example.com',
            'address' => ['name' => 'Jan Tuin', 'company' => 'Tuin BV', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071 AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'shipping_method' => 'dpd',
            'shipping_excl_cents' => 595,
            'shipping_vat_cents' => 125,
            'prices_excl' => false,
            // 3 x 12,99 + 2 x 4,50 + 7,20 shipping incl. VAT.
            'excl_cents' => 0,
            'vat_cents' => 0,
            'total_incl_cents' => 3897 + 900 + 720,
            'paid_at' => $paid ? CarbonImmutable::now() : null,
        ])->save();
        foreach ([['Sproeier', 3, 1299, 1074, 21], ['Druppelslang', 2, 450, 413, 9]] as $position => [$name, $qty, $incl, $excl, $rate]) {
            $line = new WebOrderLine;
            $line->forceFill([
                'web_order_id' => $order->id, 'position' => $position, 'code' => 'C'.$position, 'base_code' => 'C'.$position, 'name' => $name, 'unit' => 'st',
                'qty' => $qty, 'vat_rate' => $rate, 'unit_excl_cents' => $excl, 'unit_incl_cents' => $incl,
                'line_excl_cents' => $excl * $qty, 'line_incl_cents' => $incl * $qty,
            ])->save();
        }

        return $order;
    }
}
