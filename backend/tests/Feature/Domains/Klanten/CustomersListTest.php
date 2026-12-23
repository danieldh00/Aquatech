<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\Http\ExportCustomersController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WorkbookText;
use Tests\TestCase;

final class CustomersListTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/customers')->assertUnauthorized();
    }

    public function test_user_without_klanten_gets_403(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->create())->getJson('/api/customers')->assertForbidden();
    }

    public function test_wrong_query_gives_422(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->getJson('/api/customers?group=vip')->assertUnprocessable()->assertJsonValidationErrors('group');
        $this->getJson('/api/customers?archive=weg')->assertUnprocessable()->assertJsonValidationErrors('archive');
        $this->getJson('/api/customers?per_page=201')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->getJson('/api/customers?q[]=x')->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_list_gives_explicit_fields(): void
    {
        $customer = $this->customer(['name' => 'Jan Jansen', 'email' => 'jan@example.com', 'phone' => '0612345678', 'address' => "Dorpsstraat 1\n8071 AA Nunspeet"]);

        $this->actingAs(User::factory()->staff()->create())->getJson('/api/customers')
            ->assertOk()
            ->assertExactJson([
                'data' => [[
                    'id' => $customer->id,
                    'name' => 'Jan Jansen',
                    'company_name' => null,
                    'email' => 'jan@example.com',
                    'phone' => '0612345678',
                    'address' => "Dorpsstraat 1\n8071 AA Nunspeet",
                    'customer_group' => 'particulier',
                    'kvk_number' => null,
                    'vat_number' => null,
                    'vat_check' => null,
                    'business_requested' => false,
                    'wholesale' => false,
                    'wholesale_discount_bp' => 0,
                    'quote_kind' => 'handel',
                    'payment_days' => null,
                    'document_language' => 'nl',
                    'reminders_off' => false,
                    'auto_invoice' => true,
                    'login' => 'geen',
                    'archived' => false,
                    'anonymized' => false,
                    'archived_at' => null,
                    'created_at' => $customer->created_at?->toIso8601ZuluString(),
                ]],
                'total' => 1,
                'page' => 1,
                'per_page' => 50,
            ]);
    }

    public function test_every_search_word_must_match_one_of_the_fields(): void
    {
        $this->customer(['name' => 'Jan Jansen', 'address' => 'Nunspeet']);
        $this->customer(['name' => 'Piet Jansen', 'address' => 'Ermelo']);
        $this->customer(['name' => 'Karel', 'company_name' => 'Tuin_Plan BV', 'email' => 'info@tuinplan.nl']);
        $this->actingAs(User::factory()->staff()->create());

        $this->assertSame(['Jan Jansen', 'Piet Jansen'], $this->names('q=JANSEN'));
        $this->assertSame(['Jan Jansen'], $this->names('q=jansen%20nunspeet'));
        $this->assertSame(['Karel'], $this->names('q=tuin_plan'));
        $this->assertSame([], $this->names('q=tuin%25plan'));
    }

    public function test_filters_on_group_and_archive(): void
    {
        $this->customer(['name' => 'Anna']);
        $this->customer(['name' => 'Bedrijf', 'customer_group' => 'zakelijk', 'company_name' => 'Bedrijf BV']);
        $this->customer(['name' => 'Groot', 'customer_group' => 'zakelijk', 'company_name' => 'Groot BV', 'wholesale' => true]);
        $this->customer(['name' => 'Vraagt', 'business_requested_at' => now()]);
        $this->customer(['name' => 'Oud', 'archived_at' => now()]);
        $this->actingAs(User::factory()->staff()->create());

        $this->assertSame(['Anna', 'Bedrijf', 'Groot', 'Vraagt'], $this->names(''));
        $this->assertSame(['Anna', 'Vraagt'], $this->names('group=particulier'));
        $this->assertSame(['Bedrijf', 'Groot'], $this->names('group=zakelijk'));
        $this->assertSame(['Groot'], $this->names('group=groothandel'));
        $this->assertSame(['Vraagt'], $this->names('group=aanvraag'));
        $this->assertSame(['Oud'], $this->names('archive=alleen'));
        $this->assertSame(['Anna', 'Bedrijf', 'Groot', 'Oud', 'Vraagt'], $this->names('archive=alles'));
    }

    public function test_login_status_comes_from_the_linked_account(): void
    {
        $this->customer(['name' => 'A geen']);
        $this->customer(['name' => 'B actief', 'user_id' => User::factory()->withRole('klant')->create()->id]);
        $this->customer(['name' => 'C uitgenodigd', 'user_id' => User::factory()->withRole('klant')->invited()->create()->id]);
        $this->customer(['name' => 'D uit', 'user_id' => User::factory()->withRole('klant')->disabled()->create()->id]);

        $response = $this->actingAs(User::factory()->staff()->create())->getJson('/api/customers')->assertOk();

        $this->assertSame(['geen', 'actief', 'uitgenodigd', 'uitgeschakeld'], array_column($this->rows($response->json('data')), 'login'));
    }

    public function test_pages(): void
    {
        foreach (range(1, 3) as $number) {
            $this->customer(['name' => 'Klant '.$number]);
        }
        $this->actingAs(User::factory()->staff()->create());

        $this->getJson('/api/customers?page=2&per_page=2')->assertOk()
            ->assertJsonPath('total', 3)->assertJsonPath('page', 2)->assertJsonPath('data.0.name', 'Klant 3');
    }

    public function test_export_needs_a_login_and_the_right(): void
    {
        $this->getJson('/api/customers/export')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create())->getJson('/api/customers/export')->assertForbidden();
    }

    public function test_export_is_an_excel_file_and_follows_the_filter(): void
    {
        $this->customer(['name' => 'Jan Jansen']);
        $this->actingAs(User::factory()->staff()->create());

        $response = $this->get('/api/customers/export?q=jansen')->assertOk();

        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('PK', (string) $response->getContent());
        $this->assertSame(ExportCustomersController::HEADER, WorkbookText::header((string) $response->getContent()));
        // The download of a customer list is on record, as every export of personal data.
        $this->assertDatabaseHas('audit_log', ['event' => 'klanten.customers_exported', 'user_id' => auth()->id()]);
        $this->getJson('/api/customers/export?group=vip')->assertUnprocessable();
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

    /**
     * @return list<string>
     */
    private function names(string $query): array
    {
        $names = [];
        foreach ($this->rows($this->getJson('/api/customers?'.$query)->assertOk()->json('data')) as $row) {
            $this->assertIsString($row['name']);
            $names[] = $row['name'];
        }

        return $names;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(mixed $data): array
    {
        $this->assertIsArray($data);
        $rows = [];
        foreach ($data as $row) {
            $this->assertIsArray($row);
            /** @var array<string, mixed> $row */
            $rows[] = $row;
        }

        return $rows;
    }
}
