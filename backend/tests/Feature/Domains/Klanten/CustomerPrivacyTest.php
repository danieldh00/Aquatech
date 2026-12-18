<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonSheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CustomerPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401(): void
    {
        $id = Str::uuid()->toString();

        $this->getJson("/api/customers/{$id}/privacy-export")->assertUnauthorized();
        $this->getJson("/api/customers/{$id}/anonymize-preview")->assertUnauthorized();
        $this->postJson("/api/customers/{$id}/anonymize")->assertUnauthorized();
    }

    public function test_user_without_klanten_gets_403(): void
    {
        $customer = $this->customer();
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->getJson("/api/customers/{$customer->id}/privacy-export")->assertForbidden();
        $this->postJson("/api/customers/{$customer->id}/anonymize", ['confirm' => 'Jan Jansen', 'password' => 'password'])->assertForbidden();
    }

    public function test_installer_may_not_erase(): void
    {
        $customer = $this->customer();
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->postJson("/api/customers/{$customer->id}/anonymize", ['confirm' => 'Jan Jansen', 'password' => 'password'])->assertForbidden();
        $this->assertFalse(Customer::query()->findOrFail($customer->id)->isAnonymized());
    }

    public function test_unknown_customer_gives_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = Str::uuid()->toString();

        $this->getJson("/api/customers/{$id}/privacy-export")->assertNotFound();
        $this->postJson("/api/customers/{$id}/anonymize", ['confirm' => 'x', 'password' => 'password'])->assertNotFound();
    }

    public function test_export_is_an_excel_file(): void
    {
        $customer = $this->customer();
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->get("/api/customers/{$customer->id}/privacy-export")->assertOk();

        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('PK', (string) $response->getContent());
    }

    /** Strict models are on in tests: before the fix the export of a customer with a login account was a 500 (TAK-0102). */
    public function test_export_of_a_customer_with_a_login_account_shows_the_account_phone(): void
    {
        $account = User::factory()->withRole('klant')->create(['name' => 'Jan Jansen', 'email' => 'jan@example.com', 'phone' => '0699887766']);
        $customer = $this->customer();
        $customer->forceFill(['user_id' => $account->id])->save();
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->get("/api/customers/{$customer->id}/privacy-export")->assertOk();

        $file = tempnam(sys_get_temp_dir(), 'privacy');
        $this->assertIsString($file);
        file_put_contents($file, (string) $response->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        // The sheet order is Klant, Inlogaccount, ...: the account sheet is the second one.
        $this->assertMatchesRegularExpression('/<sheet name="Inlogaccount" sheetId="2"/', $workbook);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();
        unlink($file);
        $this->assertStringContainsString('0699887766', $sheet);
    }

    public function test_erase_needs_the_exact_name_and_the_password(): void
    {
        $customer = $this->customer();
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson("/api/customers/{$customer->id}/anonymize", ['password' => 'password'])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson("/api/customers/{$customer->id}/anonymize", ['confirm' => 'Jan', 'password' => 'password'])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson("/api/customers/{$customer->id}/anonymize", ['confirm' => 'Jan Jansen', 'password' => 'fout'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertSame('Jan Jansen', Customer::query()->findOrFail($customer->id)->name);
    }

    public function test_erase_scrubs_the_customer_and_cannot_be_repeated_or_restored(): void
    {
        $customer = $this->customer();
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson("/api/customers/{$customer->id}/anonymize", ['confirm' => 'Jan Jansen', 'password' => 'password'])
            ->assertOk()->assertJsonPath('customer.anonymized', true)->assertJsonPath('customer.archived', true);

        $fresh = Customer::query()->findOrFail($customer->id);
        $this->assertSame('Verwijderde persoon', $fresh->name);
        $this->assertNull($fresh->email);
        $this->assertNull($fresh->phone);
        $this->assertNull($fresh->address);

        $this->postJson("/api/customers/{$customer->id}/anonymize", ['confirm' => 'Verwijderde persoon', 'password' => 'password'])->assertUnprocessable();
        $this->postJson("/api/customers/{$customer->id}/restore")->assertStatus(422);
    }

    public function test_a_source_can_block_erasing(): void
    {
        $this->app->bind(BlockingSource::class);
        $this->app->tag(BlockingSource::class, PersonDataSource::TAG);
        $customer = $this->customer();
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson("/api/customers/{$customer->id}/anonymize-preview")->assertOk()->assertJsonFragment(['Open factuur']);
        $this->postJson("/api/customers/{$customer->id}/anonymize", ['confirm' => 'Jan Jansen', 'password' => 'password'])->assertUnprocessable();
        $this->assertFalse(Customer::query()->findOrFail($customer->id)->isAnonymized());
    }

    private function customer(): Customer
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jan Jansen', 'email' => 'jan@example.com', 'phone' => '0612345678', 'address' => "Dorpsstraat 1\n8071 AA Nunspeet"])->save();

        return $customer;
    }
}

/**
 * A test source of another domain that refuses erasing.
 */
final class BlockingSource implements PersonDataSource
{
    /** @return list<string> */
    public function tables(): array
    {
        return [];
    }

    /** @return list<PersonSheet> */
    public function sheets(Customer $customer): array
    {
        return [];
    }

    /** @return list<string> */
    public function blockers(Customer $customer): array
    {
        return ['Open factuur'];
    }

    /** @return list<string> */
    public function retainedDebtorIds(Customer $customer): array
    {
        return [];
    }

    /** @return array<string, int> */
    public function anonymize(Customer $customer): array
    {
        return [];
    }
}
