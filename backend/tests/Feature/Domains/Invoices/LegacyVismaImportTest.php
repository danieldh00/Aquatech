<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\Visma\VismaCustomer;
use App\Domains\Invoices\Visma\VismaInvoice;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Mail\LegacyMailImport;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * visma:import-oud reads a fake old schema in the same transaction as the test: invoices that are already in Visma
 * keep their link (so they never go twice), the choices and the encrypted secrets come along.
 */
final class LegacyVismaImportTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f101';

    private const string MASTER_HEX = '00112233445566778899aabbccddeeff00112233445566778899aabbccddeeff';

    private const string VISMA_INVOICE = '99999999-8888-7777-6666-555555555555';

    private const string VISMA_CUSTOMER = '12345678-1234-1234-1234-123456789012';

    private const string ARTICLE = '11111111-2222-3333-4444-555555555555';

    private const string MISSING = '0193a1c2-7d4e-7f00-8a00-00000000f1ff';

    private string $keyFile;

    private string $invoiceId;

    private string $debtorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/invoices', [
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Dorpsstraat 1\n8071 AA Nunspeet"],
            'lines' => [['description' => 'Sproeier', 'quantity' => '1', 'unit_price_cents' => 10000, 'vat_rate' => 21]],
        ])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();
        $this->invoiceId = $id;
        $debtor = Invoice::query()->whereKey($id)->value('debtor_id');
        $this->assertIsString($debtor);
        $this->debtorId = $debtor;

        $master = (string) hex2bin(self::MASTER_HEX);
        config(['database.legacy_schema' => 'oude_visma_test']);
        DB::statement('create schema oude_visma_test');
        DB::statement('create table oude_visma_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz)');
        DB::statement('create table oude_visma_test.settings (tenant_id uuid, key text, value text)');
        DB::statement('create table oude_visma_test.invoices (id uuid, tenant_id uuid, visma_invoice_id text, visma_number text, visma_synced_at timestamptz, visma_error text)');
        DB::statement('create table oude_visma_test.debtors (id uuid, tenant_id uuid, visma_customer_id text)');
        DB::table('oude_visma_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        DB::table('oude_visma_test.invoices')->insert([
            ['id' => $this->invoiceId, 'tenant_id' => self::OLD_TENANT, 'visma_invoice_id' => self::VISMA_INVOICE, 'visma_number' => '1001', 'visma_synced_at' => '2026-11-01T10:00:00Z', 'visma_error' => ''],
            ['id' => self::MISSING, 'tenant_id' => self::OLD_TENANT, 'visma_invoice_id' => self::VISMA_INVOICE, 'visma_number' => '1002', 'visma_synced_at' => '2026-11-02T10:00:00Z', 'visma_error' => ''],
        ]);
        DB::table('oude_visma_test.debtors')->insert(['id' => $this->debtorId, 'tenant_id' => self::OLD_TENANT, 'visma_customer_id' => self::VISMA_CUSTOMER]);
        $this->oldSetting('visma', ['articles' => ['producten:21' => self::ARTICLE], 'termsOfPaymentId' => self::ARTICLE, 'autoSync' => true, 'since' => '2026-01-01',
            'companyName' => 'Testadministratie', 'environment' => 'sandbox', 'paused' => false, 'parts' => ['invoices' => true, 'credits' => true, 'customers' => false]]);
        $this->oldSetting('vismaApp', ['clientId' => 'aquatech', 'environment' => 'sandbox', 'redirectUri' => 'https://hub.example.com/app/api/visma/callback']);
        $this->oldSetting('vismaClientSecret', ['enc' => LegacyMailImport::seal('client-geheim-123', $master, self::OLD_TENANT.':vismaClientSecret')]);
        $this->oldSetting('vismaRefreshToken', ['enc' => LegacyMailImport::seal('refresh-oud-456', $master, self::OLD_TENANT.':vismaRefreshToken')]);
        $this->keyFile = (string) tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($this->keyFile, self::MASTER_HEX."\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
        parent::tearDown();
    }

    public function test_dry_run_reports_and_stores_nothing(): void
    {
        $this->import(['--dry-run' => true, '--sleutelbestand' => $this->keyFile])->assertSuccessful()
            ->expectsOutputToContain('Proefrun')->expectsOutputToContain('anders gaan ze opnieuw naar Visma');

        $this->assertSame(0, VismaInvoice::query()->count());
        $this->assertFalse(app(VismaSettings::class)->connected());
    }

    public function test_imports_links_choices_and_secrets(): void
    {
        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful()->expectsOutputToContain('Opgeslagen');

        $link = VismaInvoice::query()->where('invoice_id', $this->invoiceId)->first();
        $this->assertNotNull($link);
        $this->assertSame(self::VISMA_INVOICE, $link->visma_invoice_id);
        $this->assertSame('1001', $link->visma_number);
        $this->assertSame(1, VismaInvoice::query()->count());
        $this->assertSame(self::VISMA_CUSTOMER, VismaCustomer::query()->where('debtor_id', $this->debtorId)->value('visma_customer_id'));

        $visma = app(VismaSettings::class);
        $choices = $visma->get();
        $this->assertSame(['producten:21' => self::ARTICLE], $choices['articles']);
        $this->assertTrue($choices['auto_sync']);
        $this->assertSame('2026-01-01', $choices['since']);
        $this->assertFalse($choices['parts']['customers']);
        $this->assertSame('aquatech', $visma->app()['client_id']);
        $this->assertSame('', $visma->app()['redirect_uri']);
        $this->assertSame('client-geheim-123', $visma->clientSecret());
        $this->assertSame('refresh-oud-456', $visma->refreshToken());
        $stored = DB::table('settings')->where('key', 'vismaSecrets')->value('value');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('refresh-oud-456', $stored);

        // The invoice that already is in Visma does not wait to be sent again.
        $status = $this->getJson('/api/visma')->assertOk();
        $this->assertSame(0, $status->json('pending'));
    }

    public function test_second_run_changes_nothing_and_without_key_the_secrets_stay_behind(): void
    {
        $this->import([])->assertSuccessful()->expectsOutputToContain('geef --sleutelbestand');
        $this->assertFalse(app(VismaSettings::class)->connected());
        $this->assertSame(1, VismaInvoice::query()->count());

        $this->import([])->assertSuccessful();
        $this->assertSame(1, VismaInvoice::query()->count());
        $this->assertSame(1, VismaCustomer::query()->count());
    }

    public function test_first_start_waits_for_the_invoices_and_needs_the_key_to_be_done(): void
    {
        $this->import(['--auto' => true])->assertSuccessful()->expectsOutputToContain('wacht tot de facturen');
        $this->assertSame(0, VismaInvoice::query()->count());

        (new Settings)->set('invoicesImport', ['at' => '2026-12-12T10:00:00+00:00']);
        config(['database.legacy_master_key_file' => '']);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(1, VismaInvoice::query()->count());
        $this->assertFalse((new Settings)->isStored('vismaImport'));

        config(['database.legacy_master_key_file' => $this->keyFile]);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertTrue(app(VismaSettings::class)->connected());
        $this->assertSame(1, (new Settings)->array('vismaImport')['invoices_existing'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function oldSetting(string $key, array $value): void
    {
        DB::table('oude_visma_test.settings')->insert(['tenant_id' => self::OLD_TENANT, 'key' => $key, 'value' => json_encode($value)]);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options): PendingCommand
    {
        $command = $this->artisan('visma:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
