<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Orders\OrderSlips;
use App\Domains\Webshop\Orders\ShipmentMail;
use App\Domains\Webshop\Orders\ShipmentMails;
use App\Domains\Webshop\Orders\ShipmentProofMail;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderSlip;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * Dropshipping with the customer's own packing slip (ADR 0093): placing such an order, uploading, reading and removing
 * the slip through the shop API, the orderpick app waiting for it and putting it in the parcel, and the proof of
 * delivery mail.
 */
final class DropshippingTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private string $customerId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withOnlinePayment();
        $article = $this->shopArticle('SPR-1', 1000);
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->receive($article, '10');
    }

    /** A small valid PDF with this many pages. */
    private static function pdf(int $pages = 1, string $extra = ''): string
    {
        $kids = implode(' ', array_map(static fn (int $index): string => (3 + $index).' 0 R', range(0, $pages - 1)));
        $body = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [{$kids}] /Count {$pages} >> endobj\n";
        for ($index = 0; $index < $pages; $index++) {
            $body .= (3 + $index)." 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] {$extra} >> endobj\n";
        }

        return $body."trailer << /Root 1 0 R >>\n%%EOF\n";
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function dropshipOrder(array $fields = []): string
    {
        $customer = $this->customer('zakelijk');
        $this->customerId = $customer->id;

        return $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], ['customer_id' => $customer->id, 'dropshipping' => true, 'dropship_proof_email' => 'Ontvanger@Example.NL', ...$fields]);
    }

    /**
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function upload(string $order, string $pdf, ?string $customerId = null, int $pages = 1, array $headers = []): TestResponse
    {
        $session = ShopCustomerSession::headers($this->shopHeaders(), $customerId ?? $this->customerId);

        return $this->call('PUT', '/api/shop/orders/'.$order.'/packing-slip?pages='.$pages, [], [], [],
            $this->transformHeadersToServerVars(['Content-Type' => 'application/pdf', 'Accept' => 'application/json', ...$session, ...$headers]), $pdf);
    }

    public function test_dropshipping_needs_an_account_a_delivery_and_a_proof_address(): void
    {
        $headers = $this->shopHeaders();
        $base = [
            'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd', 'shipping_excl_cents' => 0, 'payment_method' => 'online', 'lines' => [['code' => 'SPR-1', 'qty' => 1]], 'dropshipping' => true,
        ];
        $this->postJson('/api/shop/orders', [...$base, 'customer_id' => null], $headers)->assertUnprocessable()->assertJsonValidationErrors('dropship_proof_email');
        $this->postJson('/api/shop/orders', [...$base, 'customer_id' => null, 'dropship_proof_email' => 'x@example.nl'], $headers)
            ->assertUnprocessable()->assertJsonPath('code', 'dropshipping_needs_account');
        $customer = $this->customer('zakelijk');
        $this->postJson('/api/shop/orders', [...$base, 'customer_id' => $customer->id, 'payment_method' => 'rekening', 'shipping_method' => 'ophalen', 'dropship_proof_email' => 'x@example.nl'], ShopCustomerSession::headers($headers, $customer->id))
            ->assertUnprocessable()->assertJsonPath('code', 'dropshipping_no_pickup');

        $order = $this->dropshipOrder();
        $this->getJson('/api/shop/orders/'.$order, ShopCustomerSession::headers($headers, $this->customerId))->assertOk()
            ->assertJsonPath('order.dropshipping.proof_email', 'ontvanger@example.nl')
            ->assertJsonPath('order.dropshipping.slip', null);
        $plain = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]]);
        $this->assertNull(DB::table('web_orders')->where('id', $plain)->value('dropship_proof_email'));
    }

    public function test_the_customer_uploads_reads_and_removes_the_slip(): void
    {
        $order = $this->dropshipOrder();
        $other = $this->customer('zakelijk');

        $this->call('PUT', '/api/shop/orders/'.$order.'/packing-slip?pages=1', [], [], [], ['CONTENT_TYPE' => 'application/pdf', 'HTTP_ACCEPT' => 'application/json'], self::pdf())->assertUnauthorized();
        $this->upload($order, self::pdf(), $other->id)->assertNotFound();
        $this->upload($order, self::pdf(), headers: ['Content-Type' => 'text/plain'])->assertUnprocessable();
        $this->upload($order, self::pdf(), pages: 0)->assertUnprocessable()->assertJsonValidationErrors('pages');
        $this->upload($order, 'geen pdf')->assertUnprocessable()->assertJsonPath('code', 'slip_invalid');
        $this->upload($order, self::pdf(1, '/AA << /O 5 0 R >>'))->assertUnprocessable()->assertJsonPath('code', 'slip_active');
        $this->upload($order, self::pdf(11), pages: 10)->assertUnprocessable()->assertJsonPath('code', 'slip_pages');
        $this->upload($order, str_repeat('x', OrderSlips::MAX_BYTES + 1))->assertUnprocessable()->assertJsonPath('code', 'slip_size');
        // A declared length over the limit is refused before the body is read.
        $this->upload($order, self::pdf(), headers: ['Content-Length' => (string) (OrderSlips::MAX_BYTES + 1)])->assertUnprocessable()->assertJsonValidationErrors('file');
        $plain = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]], ['customer_id' => $this->customerId]);
        $this->upload($plain, self::pdf())->assertConflict()->assertJsonPath('code', 'not_dropshipping');

        $this->upload($order, self::pdf(2))->assertOk()->assertJsonPath('slip.pages', 2)->assertJsonPath('slip.name', 'Pakbon '.WebOrder::query()->select(['number'])->findOrFail($order)->number.'.pdf');
        $this->upload($order, self::pdf(3))->assertOk()->assertJsonPath('slip.pages', 3);
        $this->assertSame(1, WebOrderSlip::query()->count());
        $this->assertStringNotContainsString('%PDF', WebOrderSlip::query()->select(['data'])->firstOrFail()->data);
        $headers = $this->shopHeaders();
        $this->getJson('/api/shop/orders/'.$order, ShopCustomerSession::headers($headers, $this->customerId))->assertJsonPath('order.dropshipping.slip.pages', 3);

        $shown = $this->get('/api/shop/orders/'.$order.'/packing-slip', ShopCustomerSession::headers($headers, $this->customerId))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(self::pdf(3), $shown->getContent());
        $this->getJson('/api/shop/orders/'.$order.'/packing-slip', ShopCustomerSession::headers($headers, $other->id))->assertNotFound();

        $this->deleteJson('/api/shop/orders/'.$order.'/packing-slip', [], ShopCustomerSession::headers($headers, $other->id))->assertNotFound();
        $this->deleteJson('/api/shop/orders/'.$order.'/packing-slip', [], ShopCustomerSession::headers($headers, $this->customerId))->assertOk();
        $this->deleteJson('/api/shop/orders/'.$order.'/packing-slip', [], ShopCustomerSession::headers($headers, $this->customerId))->assertNotFound()->assertJsonPath('code', 'slip_not_found');
    }

    public function test_orderpick_waits_for_the_slip_and_puts_it_in_the_parcel(): void
    {
        $order = $this->dropshipOrder();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/orderpick/orders/'.$order)->assertConflict()->assertJsonPath('code', 'not_pickable');

        $this->upload($order, self::pdf(1))->assertOk();
        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonCount(1, 'data');
        $shipment = $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0])
            ->assertCreated()->json('shipment.id');
        $this->assertIsString($shipment);

        $slip = $this->get('/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/packing-slip.pdf')->assertOk();
        $this->assertSame(self::pdf(1), $slip->getContent());
        $this->assertNotNull(WebOrderSlip::query()->value('printed_at'));
        $this->upload($order, self::pdf(2))->assertConflict()->assertJsonPath('code', 'slip_locked');
    }

    public function test_the_proof_address_gets_a_short_shipping_mail(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        $order = $this->dropshipOrder();
        $this->upload($order, self::pdf())->assertOk();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0])->assertCreated();
        DB::table('web_order_shipments')->where('web_order_id', $order)->update(['tracking_code' => '05222000000001']);

        $this->assertSame(1, app(ShipmentMails::class)->send());
        Mail::assertQueued(ShipmentMail::class, fn (ShipmentMail $mail): bool => $mail->hasTo('jan@example.nl'));
        Mail::assertQueued(ShipmentProofMail::class, fn (ShipmentProofMail $mail): bool => $mail->hasTo('ontvanger@example.nl') && $mail->trackingCode === '05222000000001');
    }

    public function test_a_slip_of_another_organisation_is_not_found(): void
    {
        $order = $this->dropshipOrder();
        $this->upload($order, self::pdf())->assertOk();
        $other = Tenant::query()->create(['name' => 'Andere organisatie'])->id;
        DB::table('web_order_slips')->update(['tenant_id' => $other]);
        DB::table('web_order_lines')->where('web_order_id', $order)->update(['tenant_id' => $other]);
        DB::table('web_orders')->where('id', $order)->update(['tenant_id' => $other]);

        $this->getJson('/api/shop/orders/'.$order.'/packing-slip', ShopCustomerSession::headers($this->shopHeaders(), $this->customerId))->assertNotFound();
    }
}
