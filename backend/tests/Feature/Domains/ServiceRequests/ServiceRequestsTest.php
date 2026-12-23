<?php

namespace Tests\Feature\Domains\ServiceRequests;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Klanten\Customer;
use App\Domains\ServiceRequests\ServiceRequest;
use App\Domains\ServiceRequests\ServiceRequestMail;
use App\Domains\Team\Http\RejectCustomerAccount;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Meldingen (ADR 0100): the customer reports in the portal with photos, staff answer or make a work order. */
final class ServiceRequestsTest extends TestCase
{
    use RefreshDatabase;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // Customers no longer reach the app API (TAK-0170, RejectCustomerAccountTest); the portal code stays and keeps
        // its own tests, so it can come back without surprises.
        $this->withoutMiddleware(RejectCustomerAccount::class);
        CarbonImmutable::setTestNow('2026-12-01 09:00:00');
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'info@example.nl']);
        app(InvoiceSettings::class)->saveProfile(['company_name' => 'Testbedrijf', 'email' => 'kantoor@example.test']);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_routes_need_sign_in_and_the_right(): void
    {
        $this->getJson('/api/portal/requests')->assertUnauthorized();
        $this->getJson('/api/service-requests')->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/portal/requests')->assertForbidden();
        $this->getJson('/api/service-requests')->assertOk();

        [$user] = $this->customerAccount();
        $this->actingAs($user);
        $this->getJson('/api/service-requests')->assertForbidden();
        $this->actingAs(User::factory()->withRole('klant')->create());
        $this->getJson('/api/portal/requests')->assertNotFound();
    }

    public function test_customer_makes_a_melding_with_photos_and_never_sees_the_note(): void
    {
        Mail::fake();
        [$user] = $this->customerAccount();
        $this->actingAs($user);

        $this->postJson('/api/portal/requests', ['kind' => 'storing', 'subject' => ''])->assertUnprocessable()->assertJsonValidationErrors(['subject', 'description']);
        $id = $this->melding();
        $item = ServiceRequest::query()->sole();
        $this->assertSame('M-2026-0001', $item->number);
        $this->assertTrue($item->urgent);
        $this->assertSame('jan@example.com', $item->email);

        $this->post('/api/portal/requests/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => $this->png()], ['Accept' => 'application/json'])->assertCreated()->assertJsonCount(1, 'photos');
        $this->post('/api/portal/requests/'.$id.'/photos', ['photo' => UploadedFile::fake()->createWithContent('x.png', 'geen beeld'), 'thumb' => $this->png()], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $photo = $this->getJson('/api/portal/requests/'.$id)->assertOk()->assertJsonMissingPath('note')->json('photos.0.id');
        $this->assertIsString($photo);
        $this->get('/api/portal/requests/'.$id.'/photos/'.$photo.'?thumb=1')->assertOk()->assertHeader('Content-Type', 'image/png');

        DB::table('service_requests')->where('id', $id)->update(['note' => 'interne notitie']);
        $this->assertStringNotContainsString('interne notitie', (string) $this->getJson('/api/portal/requests/'.$id)->getContent());
        $this->assertStringNotContainsString('interne notitie', (string) $this->getJson('/api/portal/requests')->getContent());

        $this->deleteJson('/api/portal/requests/'.$id.'/photos/'.$photo)->assertOk()->assertJsonCount(0, 'photos');
        $this->postJson('/api/portal/requests/'.$id.'/withdraw')->assertOk()->assertJsonPath('status', 'ingetrokken');
        $this->postJson('/api/portal/requests/'.$id.'/withdraw')->assertConflict();
        $this->post('/api/portal/requests/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => $this->png()], ['Accept' => 'application/json'])->assertConflict();
        Mail::assertQueued(ServiceRequestMail::class, fn (ServiceRequestMail $mail): bool => $mail->hasTo('kantoor@example.test') && str_starts_with($mail->mailSubject, 'SPOED: Melding M-2026-0001'));
    }

    public function test_a_melding_of_another_customer_or_organisation_is_not_found(): void
    {
        [$user] = $this->customerAccount();
        [$otherUser] = $this->customerAccount('Ander', 'ander@example.com');
        $this->actingAs($otherUser);
        $foreign = $this->melding();
        $this->actingAs($user);
        $own = $this->melding();

        $this->getJson('/api/portal/requests/'.$foreign)->assertNotFound();
        $this->postJson('/api/portal/requests/'.$foreign.'/withdraw')->assertNotFound();
        $this->assertSame([$own], array_column($this->items($this->getJson('/api/portal/requests')->assertOk()->json('items')), 'id'));

        // A melding of another organisation: not found for the customer and not for staff.
        DB::table('service_requests')->where('id', $own)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson('/api/portal/requests/'.$own)->assertNotFound();
        $this->actingAs($this->admin);
        $this->getJson('/api/service-requests/'.$own)->assertNotFound();
        $this->assertNotContains($own, array_column($this->items($this->getJson('/api/service-requests')->json('items')), 'id'));
    }

    public function test_staff_answer_and_make_a_work_order_with_the_photos(): void
    {
        Mail::fake();
        [$user] = $this->customerAccount();
        $this->actingAs($user);
        $id = $this->melding();
        $this->post('/api/portal/requests/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => $this->png()], ['Accept' => 'application/json'])->assertCreated();

        $this->actingAs($this->admin);
        $this->getJson('/api/service-requests?open=1')->assertOk()->assertJsonPath('items.0.id', $id)->assertJsonPath('items.0.photo_count', 1)->assertJsonPath('kinds.storing', 'Storing');
        $this->assertArrayHasKey('address', (array) $this->getJson('/api/service-requests?open=1')->json('items.0'));
        $this->putJson('/api/service-requests/'.$id, ['status' => 'ingepland'])->assertUnprocessable();
        $this->putJson('/api/service-requests/'.$id, ['status' => 'in_behandeling', 'reply' => 'We komen dinsdag.', 'note' => 'sleutel bij buren'])->assertOk()
            ->assertJsonPath('note', 'sleutel bij buren')->assertJsonPath('status_label', 'In behandeling');
        Mail::assertQueued(ServiceRequestMail::class, fn (ServiceRequestMail $mail): bool => $mail->hasTo('jan@example.com') && str_contains($mail->text, 'We komen dinsdag.'));

        $made = $this->postJson('/api/service-requests/'.$id.'/workorder')->assertCreated()->assertJsonPath('photos_copied', 1)->assertJsonPath('request.status', 'ingepland');
        $workOrderId = $made->json('work_order_id');
        $this->assertIsString($workOrderId);
        $this->getJson('/api/workorders/'.$workOrderId)->assertOk()->assertJsonPath('title', 'Storing: Sproeiers doen het niet');
        $this->assertSame(1, DB::table('work_order_photos')->where('work_order_id', $workOrderId)->where('kind', 'voor')->count());
        $this->assertSame($this->customerIdOf($user), DB::table('work_orders')->where('id', $workOrderId)->value('customer_id'));
        $this->postJson('/api/service-requests/'.$id.'/workorder')->assertConflict();
        $this->putJson('/api/service-requests/'.$id, ['status' => 'nieuw'])->assertConflict();

        // The customer now sees the work order in the portal.
        $this->actingAs($user);
        $this->getJson('/api/portal/workorders/'.$workOrderId)->assertOk();
    }

    public function test_the_work_order_of_a_melding_does_not_take_over_costs_of_the_installation(): void
    {
        Mail::fake();
        [$user] = $this->customerAccount();
        $this->actingAs($this->admin);
        $installation = $this->postJson('/api/workorders', ['title' => 'Aanleg', 'data' => [
            'steps' => [['title' => 'Aanleg', 'hours' => 10]], 'workshop_hours' => 3,
            'materials' => [['description' => 'Lijm', 'quantity_hundredths' => 100, 'unit' => 'st', 'unit_price_cents' => 750]],
            'other_costs' => [['description' => 'Parkeren', 'quantity_hundredths' => 100, 'unit_price_cents' => 450, 'vat_rate' => 21]],
        ]])->assertCreated()->assertJsonPath('data.workshop_hours', 3)->assertJsonCount(1, 'data.other_costs')->json('id');
        $this->actingAs($user);
        $id = $this->melding();
        DB::table('service_requests')->where('id', $id)->update(['installation_id' => $installation]);

        $this->actingAs($this->admin);
        $made = $this->postJson('/api/service-requests/'.$id.'/workorder')->assertCreated()->json('work_order_id');
        $this->assertIsString($made);
        $this->getJson('/api/workorders/'.$made)->assertOk()->assertJsonPath('data.materials', [])->assertJsonPath('data.other_costs', [])
            ->assertJsonPath('data.workshop_hours', null);
    }

    private function melding(): string
    {
        $id = $this->postJson('/api/portal/requests', [
            'kind' => 'storing', 'urgent' => true, 'subject' => 'Sproeiers doen het niet', 'description' => 'Zone 2 geeft geen water meer sinds gisteren.',
            'phone' => '0612345678', 'preferred' => 'liefst ochtend',
        ])->assertCreated()->assertJsonPath('status', 'nieuw')
            // TAK-0122: the answer of a new melding has every field the portal checks (no null for an empty text).
            ->assertJsonPath('reply', '')->assertJsonPath('handled_by_name', '')->assertJsonPath('photos', [])->assertJsonPath('open', true)
            ->json('id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * @return array{User, Customer}
     */
    private function customerAccount(string $name = 'Jan Tuin', string $email = 'jan@example.com'): array
    {
        $user = User::factory()->withRole('klant')->create(['name' => $name, 'email' => $email]);
        $customer = new Customer;
        $customer->forceFill(['name' => $name, 'email' => Str::lower(Str::random(8)).'@example.com', 'user_id' => $user->id])->save();

        return [$user, $customer];
    }

    private function customerIdOf(User $user): string
    {
        $id = Customer::query()->where('user_id', $user->id)->value('id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(mixed $items): array
    {
        $this->assertIsArray($items);

        /** @var list<array<string, mixed>> $items */
        return $items;
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('foto.png', (string) base64_decode(self::PNG, true));
    }
}
