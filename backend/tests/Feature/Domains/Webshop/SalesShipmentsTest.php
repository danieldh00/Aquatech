<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Purchasing\Shipments\Transport\TransportOrderMail;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\SalesShipments\SalesShipmentMail;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Shipments of sales orders (Melding: TAK-0034): rights and tenant, the customer mails per moment (once per planned date,
 * off per shipment, never for own-transport tracking), transport orders and price requests, and the internal freight.
 */
final class SalesShipmentsTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->shopArticle('KOP-25', 400);
        $this->actingAs(User::factory()->admin()->create());
    }

    private function mailOn(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     */
    private function idOf(TestResponse $response, string $path = 'id'): string
    {
        $id = $response->json($path);
        $this->assertIsString($id);

        return $id;
    }

    /** An order of 2 x 4,00 excl. VAT for a customer with an address. */
    private function order(): string
    {
        $customer = $this->customer('particulier', ['name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"])->id;

        return $this->idOf($this->postJson('/api/webshop/manual-orders', [
            'customer_id' => $customer, 'shipping_method' => 'ophalen', 'source' => 'telefoon', 'send_confirmation' => false,
            'lines' => [['code' => 'KOP-25', 'qty' => 2]],
        ])->assertCreated());
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     */
    private function text(TestResponse $response, string $path): string
    {
        $value = $response->json($path);
        $this->assertIsString($value);

        return $value;
    }

    private function carrier(): Supplier
    {
        $carrier = Supplier::query()->create(['name' => 'Transport Westland']);
        $carrier->forceFill(['order_email' => 'planning@westland.test', 'contact_name' => 'Kees'])->save();

        return $carrier;
    }

    public function test_every_route_needs_login_and_the_right_voorraad(): void
    {
        $id = (string) Str::uuid7();
        $routes = [
            ['GET', '/api/webshop/sales-shipments'], ['POST', '/api/webshop/sales-shipments'], ['GET', "/api/webshop/sales-shipments/{$id}"],
            ['PUT', "/api/webshop/sales-shipments/{$id}"], ['DELETE', "/api/webshop/sales-shipments/{$id}"],
            ['POST', "/api/webshop/sales-shipments/{$id}/transport-orders"], ['POST', "/api/webshop/transport-orders/{$id}/convert"],
        ];
        $this->app['auth']->forgetGuards();
        $routes[] = ['GET', '/api/webshop/sales-shipments/defaults'];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_a_shipment_of_another_organisation_or_an_unknown_one_is_not_found(): void
    {
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $this->order()])->assertCreated());
        DB::table('sales_shipments')->where('id', $shipment)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        foreach ([$shipment, (string) Str::uuid7()] as $missing) {
            $this->getJson("/api/webshop/sales-shipments/{$missing}")->assertNotFound();
            $this->putJson("/api/webshop/sales-shipments/{$missing}", [])->assertNotFound();
            $this->deleteJson("/api/webshop/sales-shipments/{$missing}")->assertNotFound();
        }
        $this->postJson('/api/webshop/sales-shipments', ['web_order_id' => (string) Str::uuid7()])->assertNotFound();
        $this->postJson('/api/webshop/sales-shipments', [])->assertUnprocessable();
    }

    public function test_a_new_shipment_starts_with_the_address_and_contact_of_the_order(): void
    {
        $order = $this->order();
        $defaults = $this->getJson('/api/webshop/sales-shipments/defaults?web_order_id='.$order)->assertOk()
            ->assertJsonPath('contact_name', 'Jan Tuin')->assertJsonStructure(['pickup_address', 'delivery_address', 'contact_name', 'contact_phone']);
        $this->assertStringContainsString('Nunspeet', $this->text($defaults, 'delivery_address'));

        // The screen sends every field, also the empty ones: they still come from the order (Melding: TAK-0395).
        $this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $order, 'pickup_address' => '', 'delivery_address' => '', 'contact_name' => '', 'contact_phone' => '', 'notes' => ''])->assertCreated()
            ->assertJsonPath('delivery_address', $defaults->json('delivery_address'))->assertJsonPath('pickup_address', $defaults->json('pickup_address'))->assertJsonPath('contact_name', 'Jan Tuin');
        $this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $order, 'delivery_address' => 'Bouwplaats 3'])->assertCreated()->assertJsonPath('delivery_address', 'Bouwplaats 3');

        $this->getJson('/api/webshop/sales-shipments/defaults')->assertUnprocessable()->assertJsonValidationErrors('web_order_id');
        $this->getJson('/api/webshop/sales-shipments/defaults?web_order_id='.Str::uuid7())->assertNotFound();
        DB::table('web_orders')->where('id', $order)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson('/api/webshop/sales-shipments/defaults?web_order_id='.$order)->assertNotFound();
    }

    public function test_the_phone_number_of_a_new_shipment_needs_the_right_for_contact_details(): void
    {
        $order = $this->order();
        DB::table('web_orders')->where('id', $order)->update(['phone' => '0612345678']);
        $url = '/api/webshop/sales-shipments/defaults?web_order_id='.$order;
        $this->getJson($url)->assertOk()->assertJsonPath('contact_phone', '0612345678');

        $this->actingAs(User::factory()->withRights('verkooporders.inzien')->create());
        $this->assertStringNotContainsString('0612345678', (string) $this->getJson($url)->assertOk()->getContent());
    }

    public function test_the_document_chain_shows_a_shipment_with_only_the_right_for_sales_orders(): void
    {
        $order = $this->order();
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $order])->assertCreated());
        $fromShipment = '/api/document-chain?kind=shipment&id='.$shipment;

        $this->actingAs(User::factory()->withRights('verkooporders.inzien')->create());
        foreach ([$fromShipment, '/api/document-chain?kind=order&id='.$order] as $uri) {
            $this->getJson($uri)->assertOk()->assertJsonCount(2, 'items')
                ->assertJsonPath('items.0.kind', 'order')->assertJsonPath('items.0.id', $order)
                ->assertJsonPath('items.1.kind', 'shipment')->assertJsonPath('items.1.id', $shipment);
        }
        $this->actingAs(User::factory()->withRights('facturen.inzien')->create());
        $this->getJson($fromShipment)->assertForbidden();
    }

    public function test_a_cancelled_order_gets_no_new_shipment_and_keeps_the_existing_one(): void
    {
        $order = $this->order();
        $existing = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $order])->assertCreated());
        $this->postJson("/api/webshop/orders/{$order}/cancel")->assertOk();

        $this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $order, 'transport_mode' => 'eigen'])->assertUnprocessable()
            ->assertJsonPath('errors.web_order_id.0', 'Deze bestelling is geannuleerd; daar kun je geen zending voor maken.');
        $this->assertSame([$existing], DB::table('sales_shipments')->pluck('id')->all());
        $this->getJson('/api/webshop/sales-shipments?web_order_id='.$order)->assertOk()->assertJsonPath('shipments.0.id', $existing);
    }

    public function test_a_shipment_takes_its_details_from_the_order_and_has_a_number(): void
    {
        $detail = $this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $this->order(), 'transport_mode' => 'transporteur'])->assertCreated();
        $detail->assertJsonPath('status', 'ingepland')->assertJsonPath('customer_name', 'Jan Tuin')->assertJsonPath('contact_name', 'Jan Tuin');
        $this->assertMatchesRegularExpression('/^ZV\d{4}-0001$/', $this->text($detail, 'number'));
        $this->assertStringContainsString('Dorpsstraat 1', $this->text($detail, 'delivery_address'));
        $this->assertCount(4, (array) $detail->json('customer_mails'));
    }

    public function test_the_customer_is_mailed_at_each_moment_and_never_twice_for_the_same_date(): void
    {
        $this->mailOn();
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', [
            'web_order_id' => $this->order(), 'planned_on' => '2026-12-17', 'window_from' => '08:00', 'window_to' => '12:00',
        ])->assertCreated());
        Mail::assertQueued(SalesShipmentMail::class, 1);

        // The same date again: nothing. A new date: one mail "verplaatst".
        $this->putJson("/api/webshop/sales-shipments/{$shipment}", ['planned_on' => '2026-12-17'])->assertOk();
        Mail::assertQueued(SalesShipmentMail::class, 1);
        $this->putJson("/api/webshop/sales-shipments/{$shipment}", ['planned_on' => '2026-12-18'])->assertOk();
        Mail::assertQueued(SalesShipmentMail::class, 2);

        $underway = $this->putJson("/api/webshop/sales-shipments/{$shipment}", ['status' => 'onderweg', 'tracking_url' => 'https://track.example.nl/abc'])->assertOk();
        Mail::assertQueued(SalesShipmentMail::class, 3);
        Mail::assertQueued(SalesShipmentMail::class, fn (SalesShipmentMail $mail): bool => str_contains(implode(' ', $mail->paragraphs), 'https://track.example.nl/abc'));
        $underway->assertJsonPath('customer_mails.1.moment', 'onderweg')->assertJsonPath('customer_mails.1.sent_at', fn (mixed $sentAt): bool => is_string($sentAt));

        $this->putJson("/api/webshop/sales-shipments/{$shipment}", ['status' => 'afgeleverd'])->assertOk();
        Mail::assertQueued(SalesShipmentMail::class, 4);
        // A delivered shipment is final.
        $this->putJson("/api/webshop/sales-shipments/{$shipment}", ['notes' => 'x'])->assertUnprocessable();
    }

    public function test_a_switched_off_moment_and_own_transport_send_no_mail_or_tracking_link(): void
    {
        $this->mailOn();
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', [
            'web_order_id' => $this->order(), 'transport_mode' => 'eigen', 'mail_planned' => false, 'planned_on' => '2026-12-17', 'tracking_url' => 'https://track.example.nl/x',
        ])->assertCreated());
        Mail::assertNotQueued(SalesShipmentMail::class);
        $this->getJson("/api/webshop/sales-shipments/{$shipment}")->assertJsonPath('tracking_url', '');

        $this->putJson("/api/webshop/sales-shipments/{$shipment}", ['status' => 'onderweg'])->assertOk();
        Mail::assertQueued(SalesShipmentMail::class, fn (SalesShipmentMail $mail): bool => ! str_contains(implode(' ', $mail->paragraphs), 'track.example.nl') && str_contains(implode(' ', $mail->paragraphs), '17-12-2026'));
    }

    public function test_without_mail_settings_nothing_is_queued_or_logged(): void
    {
        Mail::fake();
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $this->order(), 'planned_on' => '2026-12-17'])->assertCreated());
        Mail::assertNothingQueued();
        $this->assertSame(0, DB::table('sales_shipment_mails')->where('sales_shipment_id', $shipment)->count());
    }

    public function test_the_customer_mail_never_shows_freight_or_the_carrier(): void
    {
        $this->mailOn();
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $this->order(), 'planned_on' => '2026-12-17'])->assertCreated());
        $this->postJson("/api/webshop/sales-shipments/{$shipment}/transport-orders", ['supplier_id' => $this->carrier()->id, 'amount_cents' => 18500])->assertCreated();
        $this->putJson("/api/webshop/sales-shipments/{$shipment}", ['status' => 'onderweg'])->assertOk();
        Mail::assertQueued(SalesShipmentMail::class, function (SalesShipmentMail $mail): bool {
            $text = implode(' ', $mail->paragraphs).$mail->mailSubject;

            return ! str_contains($text, 'Westland') && ! str_contains($text, '185');
        });
    }

    public function test_internal_block_needs_the_nacalculatie_right(): void
    {
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $this->order()])->assertCreated());
        $this->getJson("/api/webshop/sales-shipments/{$shipment}")->assertOk()->assertJsonStructure(['internal' => ['freight_cents']]);

        $this->actingAs(User::factory()->withRights('verkooporders.bewerken')->create());
        $this->getJson("/api/webshop/sales-shipments/{$shipment}")->assertOk()->assertJsonMissingPath('internal');
        $this->putJson("/api/webshop/sales-shipments/{$shipment}", ['notes' => 'x'])->assertOk()->assertJsonMissingPath('internal');
    }

    public function test_freight_is_linked_to_the_order_internally(): void
    {
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $this->order()])->assertCreated());
        $detail = $this->postJson("/api/webshop/sales-shipments/{$shipment}/transport-orders", ['supplier_id' => $this->carrier()->id, 'amount_cents' => 185, 'service' => '2 europallets'])->assertCreated();
        $detail->assertJsonPath('internal.freight_cents', 185)->assertJsonPath('internal.revenue_excl_cents', 800)->assertJsonPath('internal.after_freight_cents', 615);
        $detail->assertJsonPath('transport_orders.0.kind', 'opdracht')->assertJsonPath('transport_orders.0.delivery_to', $detail->json('delivery_address'));

        // The order the customer sees has no freight or margin.
        $orderId = $this->text($detail, 'web_order_id');
        $this->assertStringNotContainsString('freight', (string) $this->getJson("/api/webshop/orders/{$orderId}")->getContent());
    }

    public function test_a_shipment_with_a_sent_transport_order_cannot_be_deleted(): void
    {
        Mail::fake();
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $this->order()])->assertCreated());
        $created = $this->postJson("/api/webshop/sales-shipments/{$shipment}/transport-orders", ['supplier_id' => $this->carrier()->id])->assertCreated();
        $orderId = $this->idOf($created, 'transport_orders.0.id');
        $this->postJson("/api/purchasing/transport-orders/{$orderId}/send")->assertOk();

        $this->deleteJson("/api/webshop/sales-shipments/{$shipment}")->assertUnprocessable();
        $this->assertSame(1, DB::table('shipment_transport_orders')->where('id', $orderId)->count());
    }

    public function test_a_price_request_created_with_a_price_counts_as_answered(): void
    {
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $this->order()])->assertCreated());
        $this->postJson("/api/webshop/sales-shipments/{$shipment}/transport-orders", ['supplier_id' => $this->carrier()->id, 'kind' => 'prijsaanvraag', 'amount_cents' => 9000])
            ->assertCreated()->assertJsonPath('transport_orders.0.status', 'offerte_ontvangen');
    }

    public function test_own_transport_has_no_transport_order(): void
    {
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $this->order(), 'transport_mode' => 'eigen'])->assertCreated());
        $this->postJson("/api/webshop/sales-shipments/{$shipment}/transport-orders", ['supplier_id' => $this->carrier()->id])->assertUnprocessable();
    }

    public function test_a_price_request_is_answered_and_converted_into_an_order_with_the_agreed_price(): void
    {
        Mail::fake();
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $this->order()])->assertCreated());
        $first = $this->carrier();
        $second = Supplier::query()->create(['name' => 'Tweede transporteur']);
        $second->forceFill(['order_email' => 'b@carrier.test'])->save();

        $asked = $this->postJson("/api/webshop/sales-shipments/{$shipment}/transport-orders", ['supplier_id' => $first->id, 'kind' => 'prijsaanvraag'])->assertCreated();
        $asked->assertJsonPath('transport_orders.0.status', 'prijsaanvraag')->assertJsonPath('internal.freight_cents', 0);
        $second = $this->postJson("/api/webshop/sales-shipments/{$shipment}/transport-orders", ['supplier_id' => $second->id, 'kind' => 'prijsaanvraag'])->assertCreated();
        $firstId = $this->idOf($asked, 'transport_orders.0.id');
        $secondId = $this->idOf($second, 'transport_orders.1.id');

        // The mail says it is a price request and not an order; sending keeps the status.
        $this->getJson("/api/purchasing/transport-orders/{$firstId}/mail")->assertJsonPath('subject', fn (string $subject): bool => str_contains($subject, 'Prijsaanvraag'));
        $this->getJson("/api/purchasing/transport-orders/{$firstId}/pdf")->assertOk();
        $this->postJson("/api/purchasing/transport-orders/{$firstId}/send")->assertOk()->assertJsonPath('transport_orders.0.status', 'prijsaanvraag');
        Mail::assertQueued(TransportOrderMail::class, 1);

        // Not converted before the price is in.
        $this->postJson("/api/webshop/transport-orders/{$firstId}/convert")->assertUnprocessable();
        $answered = $this->putJson("/api/purchasing/transport-orders/{$firstId}", ['amount_cents' => 18500])->assertOk();
        $answered->assertJsonPath('transport_orders.0.status', 'offerte_ontvangen')->assertJsonPath('internal.freight_cents', 18500);

        $converted = $this->postJson("/api/webshop/transport-orders/{$firstId}/convert", ['send' => true])->assertOk();
        $converted->assertJsonPath('transport_orders.0.kind', 'opdracht')->assertJsonPath('transport_orders.0.amount_cents', 18500)->assertJsonPath('transport_orders.0.status', 'verstuurd');
        $this->assertSame('niet_gekozen', DB::table('shipment_transport_orders')->where('id', $secondId)->value('status'));
        Mail::assertQueued(TransportOrderMail::class, 2);
        // A closed request cannot be changed or converted.
        $this->putJson("/api/purchasing/transport-orders/{$secondId}", ['amount_cents' => 5])->assertUnprocessable();
    }

    public function test_a_price_request_for_a_potential_order_on_a_quote_sends_no_customer_mail(): void
    {
        $this->mailOn();
        $quoteId = (string) Str::uuid7();
        $tenantId = DB::table('tenants')->value('id');
        DB::table('quotes')->insert(['id' => $quoteId, 'tenant_id' => $tenantId, 'number' => 'OF-1', 'status' => 'concept', 'title' => 'x', 'customer' => '{}', 'customer_name' => 'Hoveniersbedrijf', 'quote_date' => '2026-12-10', 'valid_until' => '2027-01-10', 'excl_cents' => 432000, 'vat_breakdown' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['quote_id' => $quoteId, 'planned_on' => '2026-12-17'])->assertCreated());
        Mail::assertNothingQueued();
        $detail = $this->postJson("/api/webshop/sales-shipments/{$shipment}/transport-orders", ['supplier_id' => $this->carrier()->id, 'kind' => 'prijsaanvraag', 'amount_cents' => 18500])->assertCreated();
        $detail->assertJsonPath('quote_number', 'OF-1')->assertJsonPath('internal.revenue_excl_cents', 432000);
    }
}
