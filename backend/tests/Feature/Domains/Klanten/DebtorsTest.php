<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\Debtor;
use App\Domains\Klanten\DebtorRegistry;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DebtorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_routes_need_sign_in_and_the_right_facturen(): void
    {
        $debtor = $this->debtor();
        $this->getJson('/api/debtors')->assertUnauthorized();

        // Installateur has klanten but not facturen.
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/debtors')->assertForbidden();
        $this->getJson('/api/debtors/'.$debtor->id)->assertForbidden();
        $this->putJson('/api/debtors/'.$debtor->id, ['name' => 'X'])->assertForbidden();
    }

    public function test_unknown_debtor_gives_404_and_wrong_input_422(): void
    {
        $debtor = $this->debtor();
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/debtors/'.(string) Str::uuid())->assertNotFound();
        $this->putJson('/api/debtors/'.(string) Str::uuid(), ['name' => 'X'])->assertNotFound();
        $this->putJson('/api/debtors/'.$debtor->id, ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->putJson('/api/debtors/'.$debtor->id, ['name' => 'X', 'email' => 'geen'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->getJson('/api/debtors?per_page=0')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_list_searches_name_email_and_number(): void
    {
        $this->debtor(['number' => 1000, 'name' => 'Jan Jansen', 'email' => 'jan@example.com']);
        $this->debtor(['number' => 1001, 'name' => 'Piet', 'email' => 'piet@example.com']);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/debtors')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.number', 1001)
            ->assertJsonPath('data.0.source_label', 'Factuur');
        $this->getJson('/api/debtors?q=JAN')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Jan Jansen');
        $this->getJson('/api/debtors?q=1001')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Piet');
    }

    public function test_list_gives_invoice_count_open_amount_and_last_invoice(): void
    {
        $debtor = $this->debtor(['number' => 1000]);
        $empty = $this->debtor(['number' => 1001, 'name' => 'Leeg']);
        $this->invoice($debtor, Invoice::FINAL, 12100, '2026-03-01');
        $this->invoice($debtor, Invoice::PAID, 5000, '2026-04-02');
        $this->invoice($debtor, Invoice::FINAL, -2100, '2026-02-01');
        $this->actingAs(User::factory()->admin()->create());

        $list = $this->getJson('/api/debtors')->assertOk()->json('data');
        $this->assertIsArray($list);
        $rows = array_column($list, null, 'id');
        $this->assertSame(3, data_get($rows, $debtor->id.'.invoice_count'));
        $this->assertSame(10000, data_get($rows, $debtor->id.'.open_cents'));
        $this->assertSame('2026-04-02', data_get($rows, $debtor->id.'.last_invoice'));
        $this->assertSame(0, data_get($rows, $empty->id.'.invoice_count'));
        $this->assertNull(data_get($rows, $empty->id.'.last_invoice'));
    }

    public function test_export_is_an_excel_file_for_facturen_only_and_never_shows_another_organisation(): void
    {
        $this->debtor(['number' => 1000, 'name' => 'Jan Jansen']);
        $foreign = $this->debtor(['number' => 1001, 'name' => 'Vreemd']);
        DB::table('debtors')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->getJson('/api/debtors/export')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/debtors/export')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $response = $this->get('/api/debtors/export?q=jan')->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertDatabaseHas('audit_log', ['event' => 'klanten.debtors_exported', 'user_id' => auth()->id()]);
        $this->assertStringContainsString('debiteuren.xlsx', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('PK', (string) $response->getContent());

        $this->getJson('/api/debtors')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Jan Jansen');
        $this->getJson('/api/debtors/'.$foreign->id)->assertNotFound();
        $this->getJson('/api/debtors/export?q='.str_repeat('a', 101))->assertUnprocessable();
    }

    public function test_show_and_update(): void
    {
        $debtor = $this->debtor(['name' => 'Oud', 'email' => 'oud@example.com']);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/debtors/'.$debtor->id)->assertOk()->assertJsonPath('name', 'Oud');
        $this->putJson('/api/debtors/'.$debtor->id, ['name' => 'Nieuw', 'email' => 'Nieuw@Example.com', 'address' => "Straat 1\nNunspeet"])
            ->assertOk()->assertJsonPath('name', 'Nieuw')->assertJsonPath('email', 'nieuw@example.com')->assertJsonPath('number', $debtor->number);

        $this->assertSame('e:nieuw@example.com', $debtor->fresh()?->match_key);
    }

    public function test_the_first_debtor_number_follows_the_invoice_settings(): void
    {
        $settings = app(InvoiceSettings::class);
        $settings->save([...$settings->get(), 'debtor_start' => 5000]);
        $registry = app(DebtorRegistry::class);

        $first = $registry->ensure(['name' => 'Jan Jansen', 'email' => 'jan@example.com']);
        $second = $registry->ensure(['name' => 'Piet Gras', 'email' => 'piet@example.com']);

        $this->assertSame(5000, $first?->number);
        $this->assertSame(5001, $second?->number);
    }

    public function test_registry_finds_or_creates_with_the_next_number(): void
    {
        $registry = app(DebtorRegistry::class);
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jan'])->save();

        $first = $registry->ensure(['name' => 'Jan Jansen', 'email' => 'JAN@example.com'], $customer->id);
        $this->assertNotNull($first);
        $this->assertSame(1000, $first->number);

        // Same customer: same debtor, filled fields update it, empty ones keep the old value.
        $again = $registry->ensure(['name' => 'Jan J.', 'email' => null, 'phone' => '0612345678'], $customer->id);
        $this->assertSame($first->id, $again?->id);
        $this->assertSame('Jan J.', $again->name);
        $this->assertSame('jan@example.com', $again->email);
        $this->assertSame('0612345678', $again->phone);

        // Without customer: found again by e-mail, else a new number.
        $this->assertSame($first->id, $registry->ensure(['name' => 'Ander', 'email' => 'jan@example.com'])?->id);
        $this->assertSame(1001, $registry->ensure(['name' => 'Piet'], null, 'woo-12', 'webshop')?->number);
        $this->assertNull($registry->ensure(['name' => ' ']));
    }

    public function test_two_customers_with_the_same_name_never_share_a_debtor(): void
    {
        $registry = app(DebtorRegistry::class);
        $customers = [];
        foreach (['Dorpsstraat 1', 'Kerkweg 2'] as $address) {
            $customer = new Customer;
            $customer->forceFill(['name' => 'Jansen'])->save();
            $customers[] = [$customer->id, $address];
        }
        $first = $registry->ensure(['name' => 'Jansen', 'address' => $customers[0][1]], $customers[0][0]);
        $second = $registry->ensure(['name' => 'Jansen', 'address' => $customers[1][1]], $customers[1][0]);

        $this->assertNotSame($first?->id, $second?->id);
        $this->assertSame(['Dorpsstraat 1', $customers[0][0]], [$first?->refresh()->address, $first?->customer_id]);
        $this->assertSame($customers[1][0], $second?->customer_id);
    }

    public function test_a_name_alone_never_points_at_the_debtor_of_a_customer(): void
    {
        $registry = app(DebtorRegistry::class);
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jansen'])->save();
        $own = $registry->ensure(['name' => 'Jansen', 'address' => 'Dorpsstraat 1'], $customer->id);

        // An invoice without a customer card and without e-mail: somebody else can have this name.
        $loose = $registry->ensure(['name' => 'Jansen', 'address' => 'Kerkweg 2']);
        $this->assertNotSame($own?->id, $loose?->id);
        $this->assertSame('Dorpsstraat 1', $own?->refresh()->address);
        $this->assertSame($loose?->id, $registry->ensure(['name' => 'Jansen'])?->id);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function debtor(array $fields = []): Debtor
    {
        $debtor = new Debtor;
        $debtor->forceFill(['number' => 1000, 'name' => 'Jan', ...$fields])->save();

        return $debtor;
    }

    private function invoice(Debtor $debtor, string $status, int $totalCents, string $date): void
    {
        $invoice = new Invoice;
        $invoice->forceFill([
            'debtor_id' => $debtor->id, 'status' => $status, 'number' => 'T-'.bin2hex(random_bytes(4)), 'total_cents' => $totalCents, 'invoice_date' => $date,
            'due_date' => $date, 'customer' => ['name' => $debtor->name], 'customer_name' => $debtor->name, 'vat_breakdown' => [],
        ])->save();
    }
}
