<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Klanten\Customer;
use App\Domains\Orderpick\OrderShipped;
use App\Domains\Orderpick\Shipment;
use App\Domains\Orderpick\ShipmentCreated;
use App\Domains\Orderpick\ShipmentLine;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        $this->assertSame([$order->excl_cents, $order->vat_cents, $order->total_incl_cents], [$invoice->excl_cents, $invoice->vat_cents, $invoice->total_cents]);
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

    public function test_an_order_on_account_is_invoiced_per_shipment_for_the_shipped_part_only(): void
    {
        $order = $this->order(paid: false);
        $order->forceFill(['payment_method' => 'rekening', 'pay_status' => null])->save();
        $lines = WebOrderLine::query()->where('web_order_id', $order->id)->orderBy('position')->get();

        // First shipment: 1 of 3 sprinklers only.
        $first = $this->shipment($order, 1, [[$lines[0]->id, 1]]);
        ShipmentCreated::dispatch($order->id);
        ShipmentCreated::dispatch($order->id);
        $invoices = Invoice::query()->with('lines')->where('web_order_id', $order->id)->orderBy('created_at')->orderBy('id')->get();
        $this->assertCount(1, $invoices);
        $this->assertSame($first->id, $invoices[0]->web_order_shipment_id);
        $this->assertSame(Invoice::FINAL, $invoices[0]->status);
        $this->assertSame(['Sproeier', 'Verzendkosten (DPD)'], $invoices[0]->lines->pluck('description')->all());
        $this->assertSame(1299 + 720, $invoices[0]->total_cents);

        // Second shipment: the rest. No shipping again, nothing invoiced twice.
        $second = $this->shipment($order, 2, [[$lines[0]->id, 2], [$lines[1]->id, 2]]);
        $order->forceFill(['status' => WebOrder::SHIPPED])->save();
        ShipmentCreated::dispatch($order->id);
        OrderShipped::dispatch($order->id);
        $invoices = Invoice::query()->with('lines')->where('web_order_id', $order->id)->orderBy('created_at')->orderBy('id')->get();
        $this->assertCount(2, $invoices);
        $this->assertSame($second->id, $invoices[1]->web_order_shipment_id);
        $this->assertSame(['Sproeier', 'Druppelslang'], $invoices[1]->lines->pluck('description')->all());
        $this->assertSame(2 * 1299 + 2 * 450, $invoices[1]->total_cents);
        $this->assertSame(3897 + 900 + 720, $invoices->sum('total_cents'));

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/orders/'.$order->id.'/invoice')->assertOk()->assertJsonCount(2, 'invoices');
    }

    public function test_a_later_delivery_without_an_invoice_is_shown_and_invoiced_by_hand(): void
    {
        // Melding: TAK-0529: the invoice job of the second delivery failed.
        $order = $this->order(paid: false);
        $order->forceFill(['payment_method' => 'rekening', 'pay_status' => null])->save();
        $lines = WebOrderLine::query()->where('web_order_id', $order->id)->orderBy('position')->get();
        $this->shipment($order, 1, [[$lines[0]->id, 1]]);
        ShipmentCreated::dispatch($order->id);
        $second = $this->shipment($order, 2, [[$lines[0]->id, 2], [$lines[1]->id, 2]]);
        $order->forceFill(['status' => WebOrder::SHIPPED])->save();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/orders/'.$order->id.'/invoice')->assertOk()->assertJsonCount(1, 'invoices')->assertJsonPath('missing_deliveries', 1);
        $this->postJson('/api/webshop/orders/'.$order->id.'/invoice')->assertCreated()->assertJsonCount(2, 'invoices')->assertJsonPath('missing_deliveries', 0);
        $this->assertSame(1, Invoice::query()->where('web_order_shipment_id', $second->id)->count());
        $this->postJson('/api/webshop/orders/'.$order->id.'/invoice')->assertOk()->assertJsonCount(2, 'invoices');
        $this->assertSame(2, Invoice::query()->where('web_order_id', $order->id)->count());
    }

    public function test_a_fully_shipped_order_warns_when_the_shipment_invoices_differ_from_the_order_total(): void
    {
        $order = $this->order(paid: false);
        $order->forceFill(['payment_method' => 'rekening', 'pay_status' => null, 'status' => WebOrder::SHIPPED])->save();
        $lines = WebOrderLine::query()->where('web_order_id', $order->id)->orderBy('position')->get();
        // Only part of the order is on the shipment, so the sum cannot match.
        $this->shipment($order, 1, [[$lines[0]->id, 1]]);
        $log = Log::spy();
        ShipmentCreated::dispatch($order->id);
        $log->shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'wijken af van het besteltotaal'))->once();
    }

    public function test_a_paid_order_is_not_invoiced_again_per_shipment(): void
    {
        $order = $this->order();
        WebOrderPaid::dispatch($order->id);
        $line = WebOrderLine::query()->where('web_order_id', $order->id)->firstOrFail();
        $this->shipment($order, 1, [[$line->id, 1]]);
        ShipmentCreated::dispatch($order->id);

        $this->assertSame(1, Invoice::query()->where('web_order_id', $order->id)->count());
    }

    public function test_a_second_shipment_on_a_reopened_order_makes_no_second_whole_order_invoice(): void
    {
        $order = $this->order(paid: false);
        $order->forceFill(['payment_method' => 'rekening', 'pay_status' => null, 'status' => WebOrder::SHIPPED])->save();
        $lines = WebOrderLine::query()->where('web_order_id', $order->id)->orderBy('position')->get();
        // Shipped and invoiced as a whole (no shipments), then reopened by staff for a later delivery.
        $whole = app(WebOrderInvoicer::class)->invoice($order->id);
        $this->assertNotNull($whole);
        $order->forceFill(['status' => WebOrder::NEW])->save();

        $this->shipment($order, 1, [[$lines[0]->id, 1]]);
        ShipmentCreated::dispatch($order->id);
        $order->forceFill(['status' => WebOrder::SHIPPED])->save();
        $this->shipment($order, 2, [[$lines[1]->id, 1]]);
        ShipmentCreated::dispatch($order->id);
        OrderShipped::dispatch($order->id);

        $invoices = Invoice::query()->where('web_order_id', $order->id)->where('kind', Invoice::INVOICE)->get();
        $this->assertCount(1, $invoices);
        $this->assertSame($whole->id, $invoices->firstOrFail()->id);
    }

    /**
     * @param  list<array{0: string, 1: int}>  $pieces
     */
    private function shipment(WebOrder $order, int $number, array $pieces): Shipment
    {
        $shipment = new Shipment;
        $shipment->forceFill(['web_order_id' => $order->id, 'number' => $number, 'shipped_by_name' => 'Picker', 'carrier' => 'dpd'])->save();
        foreach ($pieces as [$lineId, $qty]) {
            (new ShipmentLine)->forceFill(['shipment_id' => $shipment->id, 'web_order_line_id' => $lineId, 'qty' => $qty])->save();
        }

        return $shipment;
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

    public function test_a_customer_without_automatic_invoicing_gets_a_concept(): void
    {
        $order = $this->orderOfManualCustomer(paid: false);
        $order->forceFill(['payment_method' => 'rekening', 'status' => WebOrder::SHIPPED])->save();

        $invoice = app(WebOrderInvoicer::class)->invoice($order->id);
        $this->assertNotNull($invoice);
        $this->assertSame(Invoice::DRAFT, $invoice->status);
        $this->assertNull($invoice->number);
    }

    public function test_a_paid_order_is_invoiced_and_paid_even_without_automatic_invoicing(): void
    {
        $order = $this->orderOfManualCustomer(paid: true);

        $invoice = app(WebOrderInvoicer::class)->invoice($order->id);
        $this->assertNotNull($invoice);
        $this->assertSame(Invoice::PAID, $invoice->status);
    }

    public function test_per_shipment_invoices_stay_concepts_for_a_customer_without_automatic_invoicing(): void
    {
        $order = $this->orderOfManualCustomer(paid: false);
        $order->forceFill(['payment_method' => 'rekening', 'pay_status' => null])->save();
        $lines = WebOrderLine::query()->where('web_order_id', $order->id)->orderBy('position')->get();
        $this->shipment($order, 1, [[$lines[0]->id, 1]]);
        ShipmentCreated::dispatch($order->id);

        $invoices = Invoice::query()->where('web_order_id', $order->id)->get();
        $this->assertCount(1, $invoices);
        $this->assertSame(Invoice::DRAFT, $invoices[0]->status);
    }

    private function orderOfManualCustomer(bool $paid): WebOrder
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jan Tuin', 'email' => 'jan@example.com', 'customer_group' => Customer::PRIVATE, 'auto_invoice' => false])->save();
        $order = $this->order($paid);
        $order->forceFill(['customer_id' => $customer->id])->save();

        return $order;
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
            // Inside it: 8,01 VAT of 46,17 at 21% and 0,74 of 9,00 at 9%.
            'excl_cents' => 5517 - 801 - 74,
            'vat_cents' => 801 + 74,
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
