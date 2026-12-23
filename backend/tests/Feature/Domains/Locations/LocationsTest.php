<?php

namespace Tests\Feature\Domains\Locations;

use App\Domains\Klanten\Customer;
use App\Domains\Locations\Http\ExportLocationsController;
use App\Domains\Locations\Locations;
use App\Domains\Settings\Settings;
use App\Domains\Team\Http\RejectCustomerAccount;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\WorkbookText;
use Tests\TestCase;

/** Installatiedossier per locatie (ADR 0101): staff see every address, a customer only their own installations. */
final class LocationsTest extends TestCase
{
    use RefreshDatabase;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    private const string ADDRESS = "Dorpsstraat 1\n8071 AA Nunspeet";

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

    public function test_the_key_matches_the_old_app_for_the_same_address(): void
    {
        // Same normalisation and hash as hub/backend/src/uitvoering/photos.js locationKey().
        $this->assertSame(Locations::keyOf('dorpsstraat 1 8071aa nunspeet'), Locations::keyOf("Dorpsstraat 1,\n8071 AA  Nunspeet"));
        $this->assertSame('l-'.substr(hash('sha256', 'dorpsstraat 1a 8071aa nunspeet'), 0, 16), Locations::keyOf('Dorpsstraat 1 A, 8071 AA Nunspeet'));
        $this->assertNull(Locations::keyOf(' , '));
    }

    public function test_staff_see_locations_with_counts_and_a_dossier(): void
    {
        [, $customer] = $this->customerAccount();
        $this->actingAs($this->admin);
        $first = $this->workOrder($customer, self::ADDRESS, 'gereed');
        $second = $this->workOrder($customer, 'dorpsstraat 1, 8071AA Nunspeet', 'gepland');
        $this->workOrder($customer, 'Kerkstraat 9, 8071 AB Nunspeet', 'gepland');
        $this->photo($first, false);
        DB::table('work_orders')->where('id', $first)->update(['data' => DB::raw("jsonb_set(data, '{report}', '{\"completed_on\": \"2026-11-20\"}')")]);
        $key = Locations::keyOf(self::ADDRESS);
        $this->assertIsString($key);

        $items = $this->rows($this->getJson('/api/locations')->assertOk()->assertHeader('Cache-Control', 'no-store, private'), 'items');
        $this->assertCount(2, $items);
        $location = collect($items)->firstWhere('key', $key);
        $this->assertIsArray($location);
        $this->assertSame(2, $location['installations']);
        $this->assertSame(1, $location['completed']);
        $this->assertSame(1, $location['photos']);
        $this->assertSame('2026-11-20', $location['last_completed_on']);

        $dossier = $this->getJson('/api/locations/'.$key)->assertOk()->assertJsonPath('customers.0.name', 'Jan Tuin');
        $this->assertEqualsCanonicalizing([$first, $second], array_column($this->rows($dossier, 'installations'), 'id'));
        $dossier->assertJsonPath('materials.0.placed_hundredths', 400)->assertJsonPath('materials.0.used_hundredths', 0);
        $installation = collect($this->rows($dossier, 'installations'))->firstWhere('id', $first);
        $this->assertIsArray($installation);
        $this->assertArrayHasKey('plan_id', $installation);
        $installationMaterials = $installation['materials'] ?? null;
        $this->assertIsArray($installationMaterials);
        $this->assertIsArray($installationMaterials[0] ?? null);
        $this->assertSame(200, $installationMaterials[0]['placed_hundredths'] ?? null);

        $this->getJson('/api/locations/l-0000000000000000')->assertNotFound();
        $this->getJson('/api/locations/onzin')->assertNotFound();
    }

    /** Half past midnight in summer is still the day before in UTC (Melding: TAK-0414). */
    public function test_a_work_order_finished_just_after_midnight_shows_the_dutch_day(): void
    {
        [, $customer] = $this->customerAccount();
        $this->actingAs($this->admin);
        $id = $this->workOrder($customer, self::ADDRESS, 'gereed');
        DB::table('work_orders')->where('id', $id)->update(['updated_at' => CarbonImmutable::parse('2026-07-01 22:30:00', 'UTC')]);

        $this->assertSame('2026-07-02', $this->rows($this->getJson('/api/locations')->assertOk(), 'items')[0]['last_completed_on'] ?? null);
    }

    public function test_the_overview_exports_to_excel_for_staff_only(): void
    {
        $this->getJson('/api/locations/export')->assertUnauthorized();
        [$user, $customer] = $this->customerAccount();
        $this->actingAs($user);
        $this->getJson('/api/locations/export')->assertForbidden();
        $this->actingAs($this->admin);
        $this->workOrder($customer, self::ADDRESS, 'gereed');
        $response = $this->get('/api/locations/export')->assertOk();
        $this->assertStringContainsString('klantdossiers.xlsx', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('PK', (string) $response->getContent());
        $bytes = (string) $response->getContent();
        $this->assertSame(['Locaties', 'Klantdossiers'], WorkbookText::sheetNames($bytes));
        $this->assertSame(ExportLocationsController::LOCATION_HEADER, WorkbookText::header($bytes));
        $this->assertSame(ExportLocationsController::CUSTOMER_HEADER, WorkbookText::header($bytes, 2));
    }

    public function test_the_account_email_is_in_the_export_only_with_the_right_klanten(): void
    {
        [$user, $customer] = $this->customerAccount();
        $this->actingAs($this->admin);
        $this->workOrder($customer, self::ADDRESS, 'gereed');
        $withRight = WorkbookText::texts((string) $this->get('/api/locations/export')->assertOk()->getContent(), 2);
        $this->assertContains($user->email, $withRight);

        $this->app['auth']->forgetGuards();
        $this->actingAs(User::factory()->withRole('planner')->create());
        $without = WorkbookText::texts((string) $this->get('/api/locations/export')->assertOk()->getContent(), 2);
        $this->assertContains($customer->name, $without);
        $this->assertNotContains($user->email, $without);
    }

    public function test_customer_sees_only_own_installations_and_shared_photos(): void
    {
        [$user, $customer] = $this->customerAccount();
        [, $other] = $this->customerAccount('Buurman');
        $this->actingAs($this->admin);
        $own = $this->workOrder($customer, self::ADDRESS, 'gereed');
        $foreign = $this->workOrder($other, self::ADDRESS, 'gereed');
        $shared = $this->photo($own, true);
        $this->photo($own, false);
        $onlyForeign = $this->workOrder($other, 'Kerkstraat 9, 8071 AB Nunspeet', 'gereed');
        $stored = DB::table('work_orders')->where('id', $own)->value('data');
        $ownData = (array) json_decode(is_string($stored) ? $stored : '{}', true);
        $ownData['instructions'] = 'sleutel onder de mat';
        $ownData['internal_note'] = 'geheim';
        DB::table('work_orders')->where('id', $own)->update(['crew' => 'Ploeg Noord', 'data' => json_encode($ownData)]);
        $key = Locations::keyOf(self::ADDRESS);
        $this->assertIsString($key);

        $this->actingAs($user);
        $portal = $this->getJson('/api/portal')->assertOk();
        $portal->assertJsonPath('work_orders.0.location', $key);
        $dossier = $this->getJson('/api/portal/locations/'.$key)->assertOk()
            ->assertJsonMissingPath('customers')->assertJsonMissingPath('installations.0.assignee_name')->assertJsonMissingPath('materials.0.used_hundredths');
        $dossier->assertJsonPath('installations.0.installer', 'Ploeg Noord')->assertJsonMissingPath('installations.0.instructions')->assertJsonMissingPath('installations.0.internal_note');
        $this->assertSame([$own], array_column($this->rows($dossier, 'installations'), 'id'));
        $this->assertNotContains($foreign, array_column($this->rows($dossier, 'installations'), 'id'));
        $photos = $dossier->json('installations.0.photos');
        $this->assertIsArray($photos);
        $this->assertSame([$shared], array_column($photos, 'id'));
        $this->assertStringNotContainsString('geheim', (string) $dossier->getContent());

        $this->getJson('/api/portal/locations/'.Locations::keyOf('Kerkstraat 9, 8071 AB Nunspeet'))->assertNotFound();
        $this->assertNotSame('', $onlyForeign);

        // Another organisation: the same address is not theirs here.
        DB::table('work_orders')->where('id', $own)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson('/api/portal/locations/'.$key)->assertNotFound();
    }

    public function test_rights_and_module(): void
    {
        $this->getJson('/api/locations')->assertUnauthorized();
        [$user] = $this->customerAccount();
        $this->actingAs($user);
        $this->getJson('/api/locations')->assertForbidden();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/portal/locations/l-0000000000000000')->assertForbidden();

        $this->actingAs($this->admin);
        $this->putJson('/api/admin/modules', ['flags' => ['installatiedossier' => false]])->assertOk();
        $this->actingAs($user);
        $this->getJson('/api/portal/locations/l-0000000000000000')->assertStatus(409);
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

    private function workOrder(Customer $customer, string $address, string $status): string
    {
        $id = $this->id($this->postJson('/api/workorders', [
            'title' => 'Aanleg', 'customer' => ['name' => $customer->name], 'internal_note' => 'geheim',
            'data' => ['materials' => [['code' => 'KBI.20.12', 'description' => 'Koppeling', 'quantity_hundredths' => 200, 'unit' => 'st']]],
        ])->assertCreated());
        DB::table('work_orders')->where('id', $id)->update(['customer_id' => $customer->id, 'customer_name' => $customer->name, 'address' => $address, 'status' => $status]);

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
