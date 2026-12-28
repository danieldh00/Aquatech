<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Purchasing\Shipments\Transport\TransportOrderMail;
use App\Domains\Stock\StockLayer;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * Transport orders of a shipment (Melding: TAK-0088): rights, tenant, numbering, mail and PDF, and the freight that
 * lands on the received goods of the shipment.
 */
final class TransportOrdersTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    private function stockUser(): User
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        return $user;
    }

    /**
     * A text value in a JSON answer.
     *
     * @param  TestResponse<Response>  $response
     */
    private function text(TestResponse $response, string $path): string
    {
        $value = $response->json($path);
        $this->assertIsString($value);

        return $value;
    }

    private function carrier(string $email = 'planning@westland.test'): Supplier
    {
        $carrier = Supplier::query()->create(['name' => 'Transport Westland']);
        $carrier->forceFill(['order_email' => $email, 'contact_name' => 'Kees'])->save();

        return $carrier;
    }

    public function test_every_route_needs_login_and_the_right_voorraad(): void
    {
        $id = (string) Str::uuid7();
        $routes = [
            ['POST', "/api/purchasing/shipments/{$id}/transport-orders"], ['POST', "/api/purchasing/shipments/{$id}/apply-freight"],
            ['PUT', "/api/purchasing/transport-orders/{$id}"], ['DELETE', "/api/purchasing/transport-orders/{$id}"],
            ['GET', "/api/purchasing/transport-orders/{$id}/mail"], ['POST', "/api/purchasing/transport-orders/{$id}/send"],
            ['GET', "/api/purchasing/transport-orders/{$id}/pdf"],
        ];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRole('picker')->create());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_an_order_of_another_organisation_or_an_unknown_one_is_not_found(): void
    {
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $carrier = $this->carrier();
        $detail = $this->postJson("/api/purchasing/shipments/{$shipment}/transport-orders", ['supplier_id' => $carrier->id])->assertCreated();
        $id = $this->text($detail, 'transport_orders.0.id');
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('shipment_transport_orders')->where('id', $id)->update(['tenant_id' => $other->id]);

        foreach ([$id, (string) Str::uuid7()] as $missing) {
            $this->putJson("/api/purchasing/transport-orders/{$missing}", [])->assertNotFound();
            $this->deleteJson("/api/purchasing/transport-orders/{$missing}")->assertNotFound();
            $this->getJson("/api/purchasing/transport-orders/{$missing}/mail")->assertNotFound();
            $this->postJson("/api/purchasing/transport-orders/{$missing}/send")->assertNotFound();
            $this->getJson("/api/purchasing/transport-orders/{$missing}/pdf")->assertNotFound();
        }
        $this->postJson('/api/purchasing/shipments/'.Str::uuid7().'/transport-orders', ['supplier_id' => $carrier->id])->assertNotFound();
    }

    public function test_input_is_checked_and_a_new_order_is_numbered(): void
    {
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $url = "/api/purchasing/shipments/{$shipment}/transport-orders";
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $this->postJson($url, ['supplier_id' => (string) Str::uuid7()])->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $carrier = $this->carrier();
        $this->postJson($url, ['supplier_id' => $carrier->id, 'status' => 'verstuurd'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->postJson($url, ['supplier_id' => $carrier->id, 'amount_cents' => -1])->assertUnprocessable()->assertJsonValidationErrors('amount_cents');

        $this->postJson($url, ['supplier_id' => $carrier->id, 'service' => 'Zeevracht Genua-Rotterdam', 'amount_cents' => 240000])->assertCreated()
            ->assertJsonPath('transport_orders.0.number', 'TO'.now('Europe/Amsterdam')->format('Y').'-0001')
            ->assertJsonPath('transport_orders.0.status', 'concept')
            ->assertJsonPath('freight.total_cents', 240000);
        $this->postJson($url, ['supplier_id' => $carrier->id, 'amount_cents' => 45000])->assertCreated()
            ->assertJsonPath('transport_orders.1.number', 'TO'.now('Europe/Amsterdam')->format('Y').'-0002')
            ->assertJsonPath('freight.total_cents', 285000);
    }

    public function test_the_order_is_mailed_with_a_pdf_and_a_second_mail_needs_resend(): void
    {
        Mail::fake();
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', ['container_number' => 'MSKU4829013', 'transport_type' => 'container_40ft', 'expected_weight_kg' => 14200, 'eta_on' => '2026-12-16', 'free_time_days' => 5])->assertCreated(), 'id');
        $carrier = $this->carrier();
        $id = $this->text($this->postJson("/api/purchasing/shipments/{$shipment}/transport-orders", ['supplier_id' => $carrier->id, 'service' => 'Container Rotterdam - magazijn', 'amount_cents' => 45000])->assertCreated(), 'transport_orders.0.id');

        $this->getJson("/api/purchasing/transport-orders/{$id}/mail")->assertOk()->assertJsonPath('to', 'planning@westland.test');
        $pdf = $this->get("/api/purchasing/transport-orders/{$id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        $this->postJson("/api/purchasing/transport-orders/{$id}/send", ['to' => 'geen-adres'])->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->postJson("/api/purchasing/transport-orders/{$id}/send")->assertOk()->assertJsonPath('transport_orders.0.status', 'verstuurd');
        Mail::assertQueued(TransportOrderMail::class, fn (TransportOrderMail $mail): bool => $mail->hasTo('planning@westland.test') && $mail->orderId === $id);

        $this->postJson("/api/purchasing/transport-orders/{$id}/send")->assertStatus(409)->assertJsonPath('code', 'already_sent');
        // A new ETA: the updated order goes out again, with the changed subject.
        $this->putJson("/api/purchasing/shipments/{$shipment}", ['eta_on' => '2026-12-20'])->assertOk();
        $this->getJson("/api/purchasing/transport-orders/{$id}/mail")->assertOk()->assertJsonPath('subject', fn ($subject) => is_string($subject) && str_starts_with($subject, 'Gewijzigde transportopdracht'));
        $this->postJson("/api/purchasing/transport-orders/{$id}/send", ['resend' => true])->assertOk();
        Mail::assertQueued(TransportOrderMail::class, 2);
        // The queue gives up on a mail (Melding: TAK-0527): the first one no longer counts, there is a newer one; the last one does, and
        // the order goes back to the mail before it.
        $this->travel(5)->minutes();
        /** @var array{TransportOrderMail, TransportOrderMail} $mails */
        $mails = Mail::queued(TransportOrderMail::class)->values()->all();
        [$first, $last] = $mails;
        $first->queuedAt -= 3600;
        $first->failed(null);
        $this->getJson("/api/purchasing/shipments/{$shipment}")->assertOk()->assertJsonPath('transport_orders.0.mail_error', null);
        $last->failed(null);
        $this->getJson("/api/purchasing/shipments/{$shipment}")->assertOk()->assertJsonPath('transport_orders.0.mail_sent_at', fn ($sent) => $sent !== null)
            ->assertJsonPath('transport_orders.0.mail_error', fn ($error) => is_string($error) && str_contains($error, 'planning@westland.test'));
        $this->postJson("/api/purchasing/transport-orders/{$id}/send", ['resend' => true])->assertOk()->assertJsonPath('transport_orders.0.mail_error', null);

        $this->putJson("/api/purchasing/transport-orders/{$id}", ['status' => 'geannuleerd'])->assertOk();
        $this->postJson("/api/purchasing/transport-orders/{$id}/send", ['resend' => true])->assertStatus(409)->assertJsonPath('code', 'not_sendable');
        $this->putJson("/api/purchasing/transport-orders/{$id}", ['service' => 'x'])->assertUnprocessable();
    }

    public function test_a_carrier_without_address_cannot_be_mailed_and_only_a_never_sent_concept_is_deleted(): void
    {
        Mail::fake();
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $bare = Supplier::query()->create(['name' => 'Zonder mail']);
        $id = $this->text($this->postJson("/api/purchasing/shipments/{$shipment}/transport-orders", ['supplier_id' => $bare->id])->assertCreated(), 'transport_orders.0.id');
        $this->postJson("/api/purchasing/transport-orders/{$id}/send")->assertStatus(409)->assertJsonPath('code', 'no_address');
        Mail::assertNothingQueued();

        $this->postJson("/api/purchasing/transport-orders/{$id}/send", ['to' => 'a@b.test'])->assertOk();
        $this->deleteJson("/api/purchasing/transport-orders/{$id}")->assertUnprocessable()->assertJsonValidationErrors('status');
        $concept = $this->text($this->postJson("/api/purchasing/shipments/{$shipment}/transport-orders", ['supplier_id' => $bare->id])->assertCreated(), 'transport_orders.1.id');
        $this->deleteJson("/api/purchasing/transport-orders/{$concept}")->assertOk()->assertJsonCount(1, 'transport_orders');
    }

    public function test_the_freight_of_a_shipment_lands_on_the_received_goods(): void
    {
        $this->stockUser();
        $supplier = Supplier::query()->create(['name' => 'Bosta']);
        $article = $this->article('KBI.20.12', 100);
        $other = $this->article('PE.32', 100);
        $received = $this->text($this->postJson('/api/purchasing/orders/received', [
            'supplier_id' => $supplier->id,
            'lines' => [['article_id' => $article->id, 'quantity' => '10', 'unit_cost_cents' => 100], ['article_id' => $other->id, 'quantity' => '20', 'unit_cost_cents' => 100]],
        ])->assertCreated(), 'id');
        $carrier = $this->carrier();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', ['order_ids' => [$received]])->assertCreated(), 'id');

        // No freight yet: nothing to spread.
        $this->postJson("/api/purchasing/shipments/{$shipment}/apply-freight")->assertStatus(409)->assertJsonPath('code', 'no_freight');
        $sea = $this->text($this->postJson("/api/purchasing/shipments/{$shipment}/transport-orders", ['supplier_id' => $carrier->id, 'amount_cents' => 2400])->assertCreated(), 'transport_orders.0.id');
        $this->postJson("/api/purchasing/shipments/{$shipment}/transport-orders", ['supplier_id' => $carrier->id, 'amount_cents' => 450])->assertCreated();

        $this->postJson("/api/purchasing/shipments/{$shipment}/apply-freight")->assertOk()
            ->assertJsonPath('applied.amount_cents', 2850)->assertJsonPath('applied.layers', 2)
            ->assertJsonPath('freight.booked_cents', 2850)->assertJsonPath('freight.received_layers', 2);
        $this->assertSame(2850, (int) StockLayer::query()->where('source', 'ontvangst')->sum('freight_cents'));

        // The carrier's invoice replaces the expected price: the total follows the real amount.
        $this->putJson("/api/purchasing/transport-orders/{$sea}", ['invoiced_cents' => 2600])->assertOk()
            ->assertJsonPath('freight.total_cents', 3050)->assertJsonPath('freight.invoiced_cents', 2600)->assertJsonPath('freight.expected_cents', 450);
        $this->postJson("/api/purchasing/shipments/{$shipment}/apply-freight")->assertOk()->assertJsonPath('freight.booked_cents', 3050);

        // A real freight invoice on the order is never overwritten by the estimate of the shipment.
        $this->postJson("/api/purchasing/orders/{$received}/freight-invoices", ['amount_cents' => 2000, 'invoice_number' => 'F-1'])->assertCreated();
        $this->postJson("/api/purchasing/shipments/{$shipment}/apply-freight")->assertStatus(409)->assertJsonPath('code', 'already_invoiced');
        $this->assertSame(2000, (int) StockLayer::query()->where('source', 'ontvangst')->sum('freight_cents'));
    }

    /** An order that comes in two shipments carries the freight of both (Melding: TAK-0388). */
    public function test_the_freight_of_a_second_shipment_of_the_same_order_adds_up(): void
    {
        $this->stockUser();
        $supplier = Supplier::query()->create(['name' => 'Bosta']);
        $article = $this->article('KBI.20.12', 100);
        $received = $this->text($this->postJson('/api/purchasing/orders/received', [
            'supplier_id' => $supplier->id, 'lines' => [['article_id' => $article->id, 'quantity' => '10', 'unit_cost_cents' => 100]],
        ])->assertCreated(), 'id');
        $carrier = $this->carrier();
        $shipments = [];
        foreach ([1000, 800, 500] as $cents) {
            $id = $this->text($this->postJson('/api/purchasing/shipments', ['order_ids' => [$received]])->assertCreated(), 'id');
            $this->postJson("/api/purchasing/shipments/{$id}/transport-orders", ['supplier_id' => $carrier->id, 'amount_cents' => $cents])->assertCreated();
            $shipments[] = [$id, $this->text($this->getJson("/api/purchasing/shipments/{$id}"), 'number')];
        }
        $booked = static fn (): int => (int) StockLayer::query()->where('source', 'ontvangst')->sum('freight_cents');

        // Only what was spread counts: the freight of a shipment that is still on its way waits for its own click.
        $this->postJson("/api/purchasing/shipments/{$shipments[0][0]}/apply-freight")->assertOk()->assertJsonPath('applied.amount_cents', 1000)->assertJsonPath('applied.with_shipments', []);
        $this->assertSame(1000, $booked());
        $this->postJson("/api/purchasing/shipments/{$shipments[1][0]}/apply-freight")->assertOk()
            ->assertJsonPath('applied.amount_cents', 1800)->assertJsonPath('applied.with_shipments', [$shipments[0][1]]);
        $this->assertSame(1800, $booked());
        // Again on the first shipment: the same total, never twice.
        $this->postJson("/api/purchasing/shipments/{$shipments[0][0]}/apply-freight")->assertOk()->assertJsonPath('applied.amount_cents', 1800);
        $this->assertSame(1800, $booked());

        // A cancelled shipment no longer counts.
        $this->putJson("/api/purchasing/shipments/{$shipments[1][0]}", ['status' => 'geannuleerd'])->assertOk();
        $this->postJson("/api/purchasing/shipments/{$shipments[0][0]}/apply-freight")->assertOk()->assertJsonPath('applied.amount_cents', 1000);
    }

    public function test_an_order_registered_at_go_is_not_cancelled_here_and_its_shipment_stays(): void
    {
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $id = $this->text($this->postJson("/api/purchasing/shipments/{$shipment}/transport-orders", ['supplier_id' => $this->carrier()->id])->assertCreated()
            ->assertJsonPath('transport_orders.0.carrier_booked', false), 'transport_orders.0.id');
        TransportOrder::query()->findOrFail($id)->forceFill(['carrier_reference' => '1234567', 'carrier_status' => 'aangemeld', 'carrier_pickup_on' => now()->addDays(3), 'carrier_pickup_from' => '09:00'])->save();

        $this->getJson("/api/purchasing/shipments/{$shipment}")->assertJsonPath('transport_orders.0.carrier_booked', true);
        $this->putJson("/api/purchasing/transport-orders/{$id}", ['status' => 'geannuleerd', 'carrier_called' => true])->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Deze transportopdracht is aangemeld bij GO!. Annuleer hem eerst bij GO! (onder Zendingseenheden).');
        $this->deleteJson("/api/purchasing/transport-orders/{$id}")->assertUnprocessable();
        $this->deleteJson("/api/purchasing/shipments/{$shipment}")->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame(TransportOrder::CONCEPT, TransportOrder::query()->findOrFail($id)->status);

        // GO! itself reported the cancellation: now it can be closed here as well.
        TransportOrder::query()->findOrFail($id)->forceFill(['carrier_status' => 'geannuleerd'])->save();
        $this->putJson("/api/purchasing/transport-orders/{$id}", ['status' => 'geannuleerd'])->assertOk();
        $this->deleteJson("/api/purchasing/shipments/{$shipment}")->assertOk();
    }

    public function test_an_order_go_no_longer_cancels_is_closed_here_after_a_phone_call(): void
    {
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $id = $this->text($this->postJson("/api/purchasing/shipments/{$shipment}/transport-orders", ['supplier_id' => $this->carrier()->id, 'amount_cents' => 5000])->assertCreated(), 'transport_orders.0.id');
        TransportOrder::query()->findOrFail($id)->forceFill(['carrier_reference' => '1234567', 'carrier_status' => 'opgehaald', 'carrier_pickup_on' => now()->subDay(), 'carrier_pickup_from' => '09:00'])->save();

        $this->getJson("/api/purchasing/shipments/{$shipment}")->assertJsonPath('transport_orders.0.carrier_booked', true)->assertJsonPath('transport_orders.0.carrier_cancellable', false);
        $this->putJson("/api/purchasing/transport-orders/{$id}", ['status' => 'geannuleerd'])->assertUnprocessable()->assertJsonValidationErrors('carrier_called');
        $this->putJson("/api/purchasing/transport-orders/{$id}", ['status' => 'geannuleerd', 'carrier_called' => true])->assertOk()
            ->assertJsonPath('transport_orders.0.status', 'geannuleerd')->assertJsonPath('freight.total_cents', 0);
        $this->deleteJson("/api/purchasing/shipments/{$shipment}")->assertOk();
    }

    public function test_a_shipment_with_a_sent_transport_order_is_not_deleted(): void
    {
        Mail::fake();
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $id = $this->text($this->postJson("/api/purchasing/shipments/{$shipment}/transport-orders", ['supplier_id' => $this->carrier()->id])->assertCreated(), 'transport_orders.0.id');
        $this->postJson("/api/purchasing/transport-orders/{$id}/send")->assertOk();

        $this->deleteJson("/api/purchasing/shipments/{$shipment}")->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->putJson("/api/purchasing/transport-orders/{$id}", ['status' => 'geannuleerd'])->assertOk();
        $this->deleteJson("/api/purchasing/shipments/{$shipment}")->assertOk();
    }
}
