<?php

namespace Tests\Feature\Domains\Portal;

use App\Domains\Klanten\Customer;
use App\Domains\Locations\Locations;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use App\Domains\Settings\Settings;
use App\Domains\Team\Http\RejectCustomerAccount;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** Mijn portaal (ADR 0083): a customer sees only their own quotes, work orders, invoices and shared photos. */
final class CustomerPortalTest extends TestCase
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
        app(Settings::class)->set('quoteProfile', ['companyName' => 'Testbedrijf', 'email' => 'kantoor@example.test']);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_routes_need_sign_in_the_right_portaal_and_a_customer_card(): void
    {
        $this->getJson('/api/portal')->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/portal')->assertForbidden();

        $this->actingAs(User::factory()->withRole('klant')->create());
        $this->getJson('/api/portal')->assertNotFound();
    }

    public function test_overview_shows_only_own_and_not_drafts(): void
    {
        [$user, $customer] = $this->customerAccount();
        [, $other] = $this->customerAccount('Ander');

        $this->actingAs($this->admin);
        $draft = $this->quote($customer, 'concept');
        $sent = $this->quote($customer, 'verzonden');
        $foreign = $this->quote($other, 'verzonden');
        $invoiceDraft = $this->invoice($customer, false);
        $invoice = $this->invoice($customer, true);
        $workOrder = $this->workOrder($customer);
        $this->workOrder($other);

        $this->actingAs($user);
        $overview = $this->getJson('/api/portal')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('customer.name', 'Jan Tuin')->assertJsonPath('contact.company_name', 'Testbedrijf');
        $this->assertSame([$sent], array_column($this->rows($overview, 'quotes'), 'id'));
        $this->assertSame([$invoice], array_column($this->rows($overview, 'invoices'), 'id'));
        $this->assertSame([$workOrder], array_column($this->rows($overview, 'work_orders'), 'id'));
        $this->assertNotContains($draft, array_column($this->rows($overview, 'quotes'), 'id'));
        $this->assertNotContains($foreign, array_column($this->rows($overview, 'quotes'), 'id'));
        $this->assertNotContains($invoiceDraft, array_column($this->rows($overview, 'invoices'), 'id'));
        $overview->assertJsonPath('work_orders.0.appointment_state', 'wacht');
    }

    public function test_only_coming_work_waits_for_an_answer_of_the_customer(): void
    {
        [$user, $customer] = $this->customerAccount();
        $this->actingAs($this->admin);
        $id = $this->workOrder($customer);
        $this->actingAs($user);

        foreach ([['gepland', '2026-12-01', 'wacht'], ['gepland', '2026-11-30', 'geen'], ['gereed', '2026-12-08', 'geen'], ['geannuleerd', '2026-12-08', 'geen']] as [$status, $date, $state]) {
            DB::table('work_orders')->where('id', $id)->update(['status' => $status, 'planned_date' => $date]);
            $this->getJson('/api/portal')->assertOk()->assertJsonPath('work_orders.0.appointment_state', $state);
        }
    }

    public function test_work_order_dossier_hides_internal_fields_and_photos(): void
    {
        [$user, $customer] = $this->customerAccount();
        [, $other] = $this->customerAccount('Ander');
        $this->actingAs($this->admin);
        $id = $this->workOrder($customer);
        $foreign = $this->workOrder($other);
        $shared = $this->photo($id, true);
        $internal = $this->photo($id, false);

        $this->actingAs($user);
        $dossier = $this->getJson('/api/portal/workorders/'.$id)->assertOk()
            ->assertJsonPath('number', WorkOrder::query()->whereKey($id)->value('number'))
            ->assertJsonPath('appointment.appointment.state', 'wacht')
            ->assertJsonMissingPath('internal_note')->assertJsonMissingPath('hours')->assertJsonMissingPath('instructions');
        $this->assertSame([$shared], array_column($this->rows($dossier, 'photos'), 'id'));
        $this->assertStringNotContainsString('geheim', (string) $dossier->getContent());

        $this->get('/api/portal/workorders/'.$id.'/photos/'.$shared.'?thumb=1')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/api/portal/workorders/'.$id.'/photos/'.$internal)->assertNotFound();
        $this->getJson('/api/portal/workorders/'.$foreign)->assertNotFound();
        $this->getJson('/api/portal/workorders/'.Str::uuid())->assertNotFound();
    }

    public function test_dossier_shows_only_the_known_design_figures_and_new_overview_fields(): void
    {
        [$user, $customer] = $this->customerAccount();
        $this->actingAs($this->admin);
        $id = $this->workOrder($customer);
        $stored = DB::table('work_orders')->where('id', $id)->value('data');
        $data = (array) json_decode(is_string($stored) ? $stored : '{}', true);
        $data['design'] = ['lawn_m2' => 120, 'sprinklers' => 8, 'cost_price' => 987654321, 'internal_note' => 'geheim'];
        $data['materials'] = [['code' => 'KBI.20.12', 'description' => 'Koppeling', 'quantity_hundredths' => 400, 'unit' => 'st', 'cost_price' => 5],
            // Behind an installation post: the customer only knows the post (ADR 0172).
            ['code' => 'ACHTER.POST', 'description' => 'Sproeier', 'quantity_hundredths' => 400, 'unit' => 'st', 'post_id' => 'p1', 'note' => 'geheim']];
        DB::table('work_orders')->where('id', $id)->update(['data' => json_encode($data), 'address' => 'Dorpsstraat 1, 1234 AB Ede']);

        $this->actingAs($user);
        $dossier = $this->getJson('/api/portal/workorders/'.$id)->assertOk()
            ->assertJsonPath('design.lawn_m2', 120)->assertJsonMissingPath('design.cost_price')->assertJsonMissingPath('design.internal_note')
            ->assertJsonPath('materials.0.code', 'KBI.20.12')->assertJsonMissingPath('materials.0.cost_price');
        $this->assertStringNotContainsString('987654321', (string) $dossier->getContent());
        $this->assertStringNotContainsString('ACHTER.POST', (string) $dossier->getContent());
        $location = $this->getJson('/api/portal/locations/'.Locations::keyOf('Dorpsstraat 1, 1234 AB Ede'))->assertOk();
        $this->assertStringContainsString('KBI.20.12', (string) $location->getContent());
        $this->assertStringNotContainsString('ACHTER.POST', (string) $location->getContent());
        $overview = $this->getJson('/api/portal')->assertOk();
        $this->assertArrayHasKey('progress', $this->rows($overview, 'work_orders')[0]);
    }

    public function test_a_work_order_of_another_organisation_is_not_found(): void
    {
        [$user, $customer] = $this->customerAccount();
        $this->actingAs($this->admin);
        $id = $this->workOrder($customer);
        $shared = $this->photo($id, true);
        DB::table('work_orders')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->actingAs($user);
        $this->getJson('/api/portal/workorders/'.$id)->assertNotFound();
        $this->get('/api/portal/workorders/'.$id.'/photos/'.$shared)->assertNotFound();
        $this->postJson('/api/portal/workorders/'.$id.'/appointment', ['answer' => 'bevestigd'])->assertNotFound();
        $this->assertSame([], $this->rows($this->getJson('/api/portal')->assertOk(), 'work_orders'));
    }

    public function test_customer_confirms_the_appointment_from_the_portal(): void
    {
        Mail::fake();
        [$user, $customer] = $this->customerAccount();
        $this->actingAs($this->admin);
        $id = $this->workOrder($customer);

        $this->actingAs($user);
        $this->postJson('/api/portal/workorders/'.$id.'/appointment', ['answer' => 'ander_moment'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson('/api/portal/workorders/'.$id.'/appointment', ['answer' => 'bevestigd'])->assertOk()
            ->assertJsonPath('appointment.state', 'bevestigd');
        $log = WorkOrder::query()->whereKey($id)->sole()->appointment;
        $this->assertSame('portaal', $log[0]['via'] ?? null);
        $this->assertSame($user->id, $log[0]['userId'] ?? null);
        $this->postJson('/api/portal/workorders/'.$id.'/appointment', ['answer' => 'bevestigd'])->assertConflict()->assertJsonPath('code', 'answered');
    }

    public function test_quote_view_answer_and_pdf_only_for_own_quotes(): void
    {
        [$user, $customer] = $this->customerAccount();
        [, $other] = $this->customerAccount('Ander');
        $this->actingAs($this->admin);
        $own = $this->quote($customer, 'verzonden');
        $draft = $this->quote($customer, 'concept');
        $foreign = $this->quote($other, 'verzonden');

        $this->actingAs($user);
        $this->getJson('/api/portal/quotes/'.$own)->assertOk()->assertJsonMissingPath('internal_note');
        $this->get('/api/portal/quotes/'.$own.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson('/api/portal/quotes/'.$draft)->assertNotFound();
        $this->getJson('/api/portal/quotes/'.$foreign)->assertNotFound();
        $this->postJson('/api/portal/quotes/'.$foreign.'/respond', ['answer' => 'afgewezen'])->assertNotFound();

        $this->postJson('/api/portal/quotes/'.$own.'/respond', ['answer' => 'afgewezen', 'reason' => 'Te duur'])->assertOk();
        $acceptance = DB::table('quotes')->where('id', $own)->value('acceptance');
        $this->assertIsString($acceptance);
        $evidence = json_decode($acceptance, true);
        $this->assertIsArray($evidence);
        $this->assertSame('portaal', $evidence['via']);
        $this->assertSame($user->id, $evidence['user_id']);
    }

    public function test_a_new_quote_is_asked_for_an_own_expired_quote_only(): void
    {
        [$user, $customer] = $this->customerAccount();
        [, $other] = $this->customerAccount('Ander');
        $this->postJson('/api/portal/quotes/'.Str::uuid().'/renewal')->assertUnauthorized();
        $this->actingAs($this->admin);
        $own = $this->quote($customer, 'verzonden');
        $foreign = $this->quote($other, 'verzonden');

        $this->actingAs($user)->postJson('/api/portal/quotes/'.$own.'/renewal')->assertConflict();
        DB::table('quotes')->update(['valid_until' => now()->subDays(3)->toDateString()]);
        $this->postJson('/api/portal/quotes/'.$own.'/renewal')->assertOk()->assertJsonPath('renewal_requested', true)->assertJsonPath('can_request_renewal', false);
        $this->postJson('/api/portal/quotes/'.$foreign.'/renewal')->assertNotFound();
        $this->assertNull(DB::table('quotes')->where('id', $foreign)->value('renewal_requested_at'));
    }

    public function test_the_terms_of_a_quote_only_for_own_quotes(): void
    {
        [$user, $customer] = $this->customerAccount();
        [, $other] = $this->customerAccount('Ander');
        $this->getJson('/api/portal/quotes/'.Str::uuid().'/terms')->assertUnauthorized();
        $this->actingAs($this->admin);
        $own = $this->quote($customer, 'verzonden');
        $draft = $this->quote($customer, 'concept');
        $foreign = $this->quote($other, 'verzonden');

        $this->actingAs($user)->getJson('/api/portal/quotes/'.$own.'/terms')->assertNotFound();
        foreach (Quote::KINDS as $kind => $label) {
            app(QuoteTermsFiles::class)->store($kind, 'voorwaarden.pdf', '%PDF-1.4 '.$label, $this->admin->id);
        }
        $this->assertStringStartsWith('%PDF-1.4', (string) $this->get('/api/portal/quotes/'.$own.'/terms')->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent());
        $this->getJson('/api/portal/quotes/'.$draft.'/terms')->assertNotFound();
        $this->getJson('/api/portal/quotes/'.$foreign.'/terms')->assertNotFound();
    }

    public function test_invoice_pdf_only_for_own_final_invoices(): void
    {
        [$user, $customer] = $this->customerAccount();
        [, $other] = $this->customerAccount('Ander');
        $this->actingAs($this->admin);
        $own = $this->invoice($customer, true);
        $draft = $this->invoice($customer, false);
        $foreign = $this->invoice($other, true);

        $this->actingAs($user);
        $this->get('/api/portal/invoices/'.$own.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/api/portal/invoices/'.$draft.'/pdf')->assertNotFound();
        $this->get('/api/portal/invoices/'.$foreign.'/pdf')->assertNotFound();
    }

    /**
     * @return array{0: User, 1: Customer}
     */
    private function customerAccount(string $name = 'Jan Tuin'): array
    {
        $user = User::factory()->withRole('klant')->create(['name' => $name]);
        $customer = new Customer;
        $customer->forceFill(['name' => $name, 'email' => Str::lower(Str::random(8)).'@example.com', 'user_id' => $user->id])->save();

        return [$user, $customer];
    }

    private function quote(Customer $customer, string $status): string
    {
        $id = $this->id($this->postJson('/api/quotes', [
            'title' => 'Beregening', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'], 'internal_note' => 'geheim',
            'lines' => [['description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal']],
        ])->assertCreated());
        DB::table('quotes')->where('id', $id)->update(['customer_id' => $customer->id, 'status' => $status]);

        return $id;
    }

    private function invoice(Customer $customer, bool $final): string
    {
        $id = $this->id($this->postJson('/api/invoices', [
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Dorpsstraat 1\n8071 AA Nunspeet"],
            'lines' => [['description' => 'Sproeier', 'quantity' => '1', 'unit_price_cents' => 10000, 'vat_rate' => 21]],
        ])->assertCreated());
        DB::table('invoices')->where('id', $id)->update(['customer_id' => $customer->id]);
        if ($final) {
            $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();
        }

        return $id;
    }

    private function workOrder(Customer $customer): string
    {
        $id = $this->id($this->postJson('/api/workorders', [
            'title' => 'Onderhoud', 'customer' => ['name' => 'Jan Tuin'], 'internal_note' => 'geheim', 'instructions' => 'sleutel onder de mat',
        ])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/schedule', ['planned_date' => '2026-12-08', 'start_time' => '08:00'])->assertOk();
        DB::table('work_orders')->where('id', $id)->update(['customer_id' => $customer->id]);

        return $id;
    }

    private function photo(string $workOrderId, bool $shared): string
    {
        $png = fn (): UploadedFile => UploadedFile::fake()->createWithContent('foto.png', (string) base64_decode(self::PNG, true));

        return $this->id($this->post('/api/workorders/'.$workOrderId.'/photos', ['photo' => $png(), 'thumb' => $png(), 'customer_visible' => $shared ? '1' : '0'], ['Accept' => 'application/json'])->assertCreated());
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<array<string, mixed>>
     */
    private function rows(TestResponse $response, string $key): array
    {
        $rows = $response->json($key);
        $this->assertIsArray($rows);

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function id(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }
}
