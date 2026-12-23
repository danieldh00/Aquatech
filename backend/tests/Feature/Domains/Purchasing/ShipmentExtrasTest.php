<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\Shipments\Transport\TransportOrderMail;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Documents, legs and planned-versus-actual dates of a shipment (Melding: TAK-0088, slice 2): rights, tenant, the
 * encrypted PDF, which files go with the transport order mail, the deviation flag and the route average.
 */
final class ShipmentExtrasTest extends TestCase
{
    use RefreshDatabase;

    private function stockUser(): User
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        return $user;
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function text(TestResponse $response, string $path): string
    {
        $value = $response->json($path);
        $this->assertIsString($value);

        return $value;
    }

    public function test_every_route_needs_login_and_the_right_voorraad(): void
    {
        $id = (string) Str::uuid7();
        $routes = [['PUT', "/api/purchasing/shipments/{$id}/legs"], ['POST', "/api/purchasing/shipments/{$id}/documents"], ['GET', "/api/purchasing/shipment-documents/{$id}"], ['PUT', "/api/purchasing/shipment-documents/{$id}"], ['DELETE', "/api/purchasing/shipment-documents/{$id}"]];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRole('picker')->create());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_a_document_is_stored_encrypted_opened_flagged_and_deleted(): void
    {
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $url = "/api/purchasing/shipments/{$shipment}/documents";
        $pdf = "%PDF-1.4\npackinglist\n%%EOF";

        $this->post($url, ['file' => UploadedFile::fake()->createWithContent('x.pdf', 'geen pdf')], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonPath('code', 'invalid_file');
        $detail = $this->post($url, ['file' => UploadedFile::fake()->createWithContent('packing.pdf', $pdf)], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('documents.0.name', 'packing.pdf')->assertJsonPath('documents.0.with_transport_order', false);
        $id = $this->text($detail, 'documents.0.id');
        $this->post($url, ['file' => UploadedFile::fake()->createWithContent('copy.pdf', $pdf)], ['Accept' => 'application/json'])->assertStatus(409)->assertJsonPath('code', 'duplicate');

        $stored = DB::table('shipment_documents')->value('data');
        $this->assertIsString($stored);
        $this->assertNotSame($pdf, $stored);
        $this->assertSame($pdf, $this->get("/api/purchasing/shipment-documents/{$id}")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent());

        $this->putJson("/api/purchasing/shipment-documents/{$id}", [])->assertUnprocessable();
        $this->putJson("/api/purchasing/shipment-documents/{$id}", ['with_transport_order' => true])->assertOk()->assertJsonPath('documents.0.with_transport_order', true);
        $this->getJson("/api/purchasing/shipments/{$shipment}")->assertOk()->assertJsonPath('documents.0.with_transport_order', true);

        $this->deleteJson("/api/purchasing/shipment-documents/{$id}")->assertOk()->assertJsonPath('documents', []);
        $this->getJson("/api/purchasing/shipment-documents/{$id}")->assertNotFound();
    }

    public function test_a_document_of_another_organisation_is_not_found(): void
    {
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $id = $this->text($this->post("/api/purchasing/shipments/{$shipment}/documents", ['file' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\na\n%%EOF")], ['Accept' => 'application/json'])->assertCreated(), 'documents.0.id');
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('shipment_documents')->where('id', $id)->update(['tenant_id' => $other->id]);

        $this->getJson("/api/purchasing/shipment-documents/{$id}")->assertNotFound();
        $this->putJson("/api/purchasing/shipment-documents/{$id}", ['with_transport_order' => true])->assertNotFound();
        $this->deleteJson("/api/purchasing/shipment-documents/{$id}")->assertNotFound();
    }

    public function test_chosen_documents_go_with_the_transport_order_mail(): void
    {
        Mail::fake();
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $carrier = Supplier::query()->create(['name' => 'Transport Westland']);
        $carrier->forceFill(['order_email' => 'planning@westland.test'])->save();
        $order = $this->text($this->postJson("/api/purchasing/shipments/{$shipment}/transport-orders", ['supplier_id' => $carrier->id])->assertCreated(), 'transport_orders.0.id');
        $chosen = $this->text($this->post("/api/purchasing/shipments/{$shipment}/documents", ['file' => UploadedFile::fake()->createWithContent('bl.pdf', "%PDF-1.4\nbl\n%%EOF")], ['Accept' => 'application/json'])->assertCreated(), 'documents.0.id');
        $this->post("/api/purchasing/shipments/{$shipment}/documents", ['file' => UploadedFile::fake()->createWithContent('factuur.pdf', "%PDF-1.4\nfactuur\n%%EOF")], ['Accept' => 'application/json'])->assertCreated();
        $this->putJson("/api/purchasing/shipment-documents/{$chosen}", ['with_transport_order' => true])->assertOk();
        $this->postJson("/api/purchasing/transport-orders/{$order}/send", ['subject' => 'Eigen onderwerp', 'text' => "Eigen tekst\n\nGroet"])->assertOk();

        Mail::assertQueued(TransportOrderMail::class, function (TransportOrderMail $mail): bool {
            $names = array_map(static fn ($attachment): string => (string) $attachment->as, $mail->attachments());

            return $mail->mailSubject === 'Eigen onderwerp' && str_contains($mail->text, 'Eigen tekst') && count($names) === 2 && in_array('bl.pdf', $names, true);
        });
    }

    public function test_documents_too_large_for_one_mail_are_refused_before_sending(): void
    {
        Mail::fake();
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $carrier = Supplier::query()->create(['name' => 'Transport Westland']);
        $carrier->forceFill(['order_email' => 'planning@westland.test'])->save();
        $order = $this->text($this->postJson("/api/purchasing/shipments/{$shipment}/transport-orders", ['supplier_id' => $carrier->id])->assertCreated(), 'transport_orders.0.id');
        $document = $this->text($this->post("/api/purchasing/shipments/{$shipment}/documents", ['file' => UploadedFile::fake()->createWithContent('bl.pdf', "%PDF-1.4\nbl\n%%EOF")], ['Accept' => 'application/json'])->assertCreated(), 'documents.0.id');
        $this->putJson("/api/purchasing/shipment-documents/{$document}", ['with_transport_order' => true])->assertOk();
        DB::table('shipment_documents')->where('id', $document)->update(['size' => 4 * 1024 * 1024]);

        $this->postJson("/api/purchasing/transport-orders/{$order}/send")->assertStatus(409)->assertJsonPath('code', 'attachments_too_large')
            ->assertJsonPath('message', fn (mixed $message): bool => is_string($message) && str_contains($message, '4,0 MB'));
        Mail::assertNothingQueued();

        // Without the tick the same order goes out.
        $this->putJson("/api/purchasing/shipment-documents/{$document}", ['with_transport_order' => false])->assertOk();
        $this->postJson("/api/purchasing/transport-orders/{$order}/send")->assertOk();
    }

    public function test_legs_are_replaced_and_checked(): void
    {
        $this->stockUser();
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $url = "/api/purchasing/shipments/{$shipment}/legs";
        $this->putJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('legs');
        $this->putJson($url, ['legs' => [['departure_on' => 'morgen']]])->assertUnprocessable();

        $this->putJson($url, ['legs' => [
            ['load_port' => 'Shanghai', 'discharge_port' => 'Singapore', 'vessel' => 'MSC Anna', 'vessel_imo' => '9234567', 'departure_on' => '2026-11-01', 'arrival_on' => '2026-11-08'],
            ['load_port' => 'Singapore', 'discharge_port' => 'Rotterdam', 'vessel' => 'Maersk Tirana'],
        ]])->assertOk()->assertJsonPath('legs.0.vessel', 'MSC Anna')->assertJsonPath('legs.1.vessel', 'Maersk Tirana')->assertJsonCount(2, 'legs');
        $this->putJson($url, ['legs' => []])->assertOk()->assertJsonPath('legs', []);
    }

    public function test_the_deviation_is_flagged_and_the_route_average_comes_from_earlier_shipments(): void
    {
        $this->stockUser();
        $route = ['load_port' => 'Shanghai', 'discharge_port' => 'Rotterdam', 'status' => 'ontvangen'];
        $this->postJson('/api/purchasing/shipments', [...$route, 'departure_on' => '2026-01-01', 'transit_days' => 30, 'arrival_on' => '2026-02-05'])->assertCreated()
            ->assertJsonPath('deviation_days', 5)->assertJsonPath('deviation_flagged', true)->assertJsonPath('route_average', null);
        $this->postJson('/api/purchasing/shipments', [...$route, 'departure_on' => '2026-03-01', 'transit_days' => 30, 'arrival_on' => '2026-03-29'])->assertCreated()
            ->assertJsonPath('deviation_days', -2)->assertJsonPath('deviation_flagged', false)
            ->assertJsonPath('route_average.count', 1)->assertJsonPath('route_average.average_transit_days', 35)->assertJsonPath('route_average.average_deviation_days', 5);

        $open = $this->postJson('/api/purchasing/shipments', ['load_port' => 'shanghai', 'discharge_port' => 'ROTTERDAM', 'departure_on' => '2026-06-01'])->assertCreated()
            ->assertJsonPath('deviation_days', null)->assertJsonPath('route_average.count', 2)->assertJsonPath('route_average.average_transit_days', 32);
        $this->assertSame(1.5, $open->json('route_average.average_deviation_days'));
    }
}
