<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Klanten\Customer;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\FakesPdok;
use Tests\TestCase;

final class CustomerImportTest extends TestCase
{
    use FakesPdok;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
    }

    public function test_guest_gets_401(): void
    {
        $this->postJson('/api/customers/import')->assertUnauthorized();
        $this->getJson('/api/customers/import/template')->assertUnauthorized();
    }

    public function test_user_without_klanten_gets_403(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->getJson('/api/customers/import/template')->assertForbidden();
        $this->postJson('/api/customers/import', ['file' => $this->file([['Naam' => 'Jan']])])->assertForbidden();
    }

    public function test_template_is_an_excel_file(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $response = $this->get('/api/customers/import/template')->assertOk();

        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('PK', (string) $response->getContent());
    }

    public function test_missing_or_wrong_file_gives_422(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->postJson('/api/customers/import', [])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/api/customers/import', ['file' => UploadedFile::fake()->createWithContent('klanten.xlsx', 'naam;email')])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/api/customers/import', ['file' => $this->file([['E-mail' => 'jan@example.com']])])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_preview_shows_new_changed_unchanged_and_wrong_rows(): void
    {
        $this->customer(['name' => 'Oud Naam', 'email' => 'oud@example.com', 'phone' => '0611111111']);
        $this->customer(['name' => 'Gelijk', 'email' => 'gelijk@example.com']);
        $this->actingAs(User::factory()->staff()->create());

        $response = $this->postJson('/api/customers/import', ['file' => $this->file([
            ['Naam' => 'Nieuwe Klant', 'E-mail' => 'nieuw@example.com'],
            ['Naam' => 'Oud Naam', 'E-mail' => 'oud@example.com', 'Telefoon' => '0622222222'],
            ['Naam' => 'Gelijk', 'E-mail' => 'gelijk@example.com'],
            ['Naam' => '', 'E-mail' => 'leeg@example.com'],
        ])])->assertOk();

        $response->assertJsonPath('counts.nieuw', 1)->assertJsonPath('counts.wijzigt', 1)->assertJsonPath('counts.ongewijzigd', 1)->assertJsonPath('counts.fout', 1);
        $this->assertSame(2, Customer::query()->count());
    }

    public function test_apply_writes_new_and_changed_customers(): void
    {
        $this->customer(['name' => 'Oud Naam', 'email' => 'oud@example.com']);
        $this->actingAs(User::factory()->staff()->create());

        $this->postJson('/api/customers/import', ['apply' => true, 'file' => $this->file([
            ['Naam' => 'Nieuwe Klant', 'E-mail' => 'nieuw@example.com', 'Adres' => 'Hoofdstraat 1, 8071 AB Nunspeet'],
            ['Naam' => 'Oud Naam', 'E-mail' => 'oud@example.com', 'Telefoon' => '0622222222'],
        ])])->assertOk()->assertJsonPath('created', 1)->assertJsonPath('updated', 1);

        $new = Customer::query()->where('email', 'nieuw@example.com')->firstOrFail();
        $this->assertSame("Hoofdstraat 1\n8071 AB Nunspeet", $new->address);
        $this->assertSame('0622222222', Customer::query()->where('email', 'oud@example.com')->firstOrFail()->phone);
    }

    public function test_a_changed_group_answers_the_open_business_request(): void
    {
        $this->customer(['name' => 'Tuin BV', 'email' => 'tuin@example.com', 'customer_group' => 'particulier', 'business_requested_at' => now()]);
        $this->customer(['name' => 'Wacht BV', 'email' => 'wacht@example.com', 'customer_group' => 'particulier', 'business_requested_at' => now()]);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/customers/import', ['apply' => true, 'file' => $this->file([
            ['Naam' => 'Tuin BV', 'Bedrijfsnaam' => 'Tuin BV', 'E-mail' => 'tuin@example.com', 'Klantgroep' => 'zakelijk'],
            ['Naam' => 'Wacht BV', 'E-mail' => 'wacht@example.com', 'Telefoon' => '0622222222'],
        ])])->assertOk()->assertJsonPath('updated', 2);

        $this->assertNull(Customer::query()->where('email', 'tuin@example.com')->sole()->business_requested_at);
        $this->assertNotNull(Customer::query()->where('email', 'wacht@example.com')->sole()->business_requested_at);
    }

    public function test_apply_with_errors_gives_409_unless_skipped(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $rows = [['Naam' => 'Goed', 'E-mail' => 'goed@example.com'], ['Naam' => 'Fout', 'E-mail' => 'geen-mail']];

        $this->postJson('/api/customers/import', ['apply' => true, 'file' => $this->file($rows)])->assertStatus(409)->assertJsonPath('counts.fout', 1);
        $this->assertSame(0, Customer::query()->count());

        $this->postJson('/api/customers/import', ['apply' => true, 'skip_errors' => true, 'file' => $this->file($rows)])
            ->assertOk()->assertJsonPath('created', 1)->assertJsonPath('skipped', 1);
        $this->assertSame(1, Customer::query()->count());
    }

    public function test_unknown_address_is_a_problem(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->postJson('/api/customers/import', ['file' => $this->file([['Naam' => 'Jan', 'Adres' => 'Nergens 9, 6000 AA Niemandsland']])])
            ->assertOk()->assertJsonPath('counts.fout', 1);
    }

    public function test_business_data_needs_an_admin(): void
    {
        $rows = [['Naam' => 'Jan', 'Bedrijfsnaam' => 'Tuin BV', 'Klantgroep' => 'zakelijk']];

        $this->actingAs(User::factory()->staff()->create());
        $this->postJson('/api/customers/import', ['file' => $this->file($rows)])->assertOk()->assertJsonPath('counts.fout', 1);

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/customers/import', ['file' => $this->file($rows)])->assertOk()->assertJsonPath('counts.nieuw', 1);
    }

    public function test_same_email_twice_in_one_file_is_wrong(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->postJson('/api/customers/import', ['file' => $this->file([
            ['Naam' => 'Jan', 'E-mail' => 'dubbel@example.com'],
            ['Naam' => 'Piet', 'E-mail' => 'dubbel@example.com'],
        ])])->assertOk()->assertJsonPath('counts.nieuw', 1)->assertJsonPath('counts.fout', 1);
    }

    /**
     * @param  list<array<string, string>>  $rows
     */
    private function file(array $rows): UploadedFile
    {
        $header = [];
        foreach ($rows as $row) {
            foreach (array_keys($row) as $key) {
                $header[$key] = $key;
            }
        }
        $header = array_values($header);
        $table = array_map(static fn (array $row): array => array_map(static fn (string $key): string => $row[$key] ?? '', $header), $rows);

        return UploadedFile::fake()->createWithContent('klanten.xlsx', (new XlsxWriter)->build([['name' => 'Klanten', 'header' => $header, 'rows' => $table]]));
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function customer(array $fields): Customer
    {
        $customer = new Customer;
        $customer->forceFill($fields)->save();

        return $customer;
    }
}
