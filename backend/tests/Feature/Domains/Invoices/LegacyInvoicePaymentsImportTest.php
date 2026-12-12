<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Payments\InvoicePayment;
use App\Domains\Invoices\Reminders\InvoiceReminder;
use App\Domains\Invoices\Reminders\PaymentReminderSettings;
use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * factuurbetalingen:import-oud reads a fake old schema in the same transaction as the test: payments in cents,
 * reminders (an interrupted one becomes failed), and the reminder settings from the archive of the old settings.
 */
final class LegacyInvoicePaymentsImportTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f101';

    private const string MISSING = '0193a1c2-7d4e-7f00-8a00-00000000f1ff';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/invoices', [
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'],
            'lines' => [['description' => 'Sproeier', 'quantity' => '1', 'unit_price_cents' => 10000, 'vat_rate' => 21]],
        ])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();

        config(['database.legacy_schema' => 'oude_betaal_test']);
        DB::statement('create schema oude_betaal_test');
        DB::statement('create table oude_betaal_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz)');
        DB::statement('create table oude_betaal_test.invoices (id uuid, tenant_id uuid)');
        DB::statement('create table oude_betaal_test.invoice_payments (id uuid, tenant_id uuid, invoice_id uuid, mollie_id text, status text, amount numeric(14,2), checkout_url text, method text, mode text, created_at timestamptz, paid_at timestamptz)');
        DB::statement('create table oude_betaal_test.invoice_reminders (id uuid, tenant_id uuid, invoice_id uuid, step_key text, status text, sent_at timestamptz, sent_to text, reason text, days_overdue bigint)');
        DB::table('oude_betaal_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        DB::table('oude_betaal_test.invoice_payments')->insert([
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000a001', 'tenant_id' => self::OLD_TENANT, 'invoice_id' => $id, 'mollie_id' => 'tr_oud123', 'status' => 'betaald', 'amount' => 121.00,
                'checkout_url' => 'https://www.mollie.com/checkout/x', 'method' => 'ideal', 'mode' => 'live', 'created_at' => '2026-11-01T10:00:00Z', 'paid_at' => '2026-11-01T10:05:00Z'],
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000a002', 'tenant_id' => self::OLD_TENANT, 'invoice_id' => self::MISSING, 'mollie_id' => 'tr_oud456', 'status' => 'open', 'amount' => 10,
                'checkout_url' => '', 'method' => '', 'mode' => '', 'created_at' => '2026-11-01T10:00:00Z', 'paid_at' => null],
        ]);
        DB::table('oude_betaal_test.invoice_reminders')->insert([
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000b001', 'tenant_id' => self::OLD_TENANT, 'invoice_id' => $id, 'step_key' => 'herinnering', 'status' => 'verstuurd',
                'sent_at' => '2026-10-20T08:00:00Z', 'sent_to' => 'klant@example.com', 'reason' => '', 'days_overdue' => 7],
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000b002', 'tenant_id' => self::OLD_TENANT, 'invoice_id' => $id, 'step_key' => 'aanmaning', 'status' => 'verzenden',
                'sent_at' => '2026-11-03T08:00:00Z', 'sent_to' => '', 'reason' => '', 'days_overdue' => 21],
        ]);
        (new Settings)->set(ParkedSettings::KEY, ['values' => [
            'paymentReminders' => ['enabled' => true, 'stopAfterDays' => 120, 'steps' => [['key' => 'herinnering', 'enabled' => true, 'days' => 10], ['key' => 'laatste_aanmaning', 'enabled' => true, 'days' => 50]]],
            'mailLayout' => ['templates' => ['factuur_herinnering' => ['subject' => 'Eigen onderwerp {nummer}', 'body' => 'Eigen tekst']]],
        ]]);
    }

    public function test_auto_waits_for_invoices_and_settings_then_takes_everything_over_once(): void
    {
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, InvoicePayment::query()->count());

        (new Settings)->set('invoicesImport', ['at' => now()->toIso8601String()]);
        (new Settings)->set('settingsImport', ['at' => now()->toIso8601String()]);
        $this->import(['--auto' => true])->assertSuccessful();

        $payment = InvoicePayment::query()->sole();
        $this->assertSame([12100, 'betaald', 'tr_oud123', 'ideal'], [$payment->amount_cents, $payment->status, $payment->provider_id, $payment->method]);
        $this->assertSame(['aanmaning' => 'mislukt', 'herinnering' => 'verstuurd'], InvoiceReminder::query()->pluck('status', 'step_key')->sortKeys()->all());

        $settings = app(PaymentReminderSettings::class)->get();
        $this->assertSame(120, $settings['stop_after_days']);
        $this->assertSame([10, 21, 50], array_column($settings['steps'], 'days'));
        $this->assertSame('Eigen onderwerp {nummer}', $settings['steps'][0]['subject']);
        $this->assertSame([true, true, true], array_column($settings['steps'], 'enabled'));
        $stored = (new Settings)->array('invoicePaymentsImport');
        $this->assertSame([1, 1, 2, 1], [$stored['payments_created'], $stored['payments_skipped'], $stored['reminders_created'], $stored['settings']]);

        // Once: a second start does nothing, and a manual run finds everything already here.
        $this->import(['--auto' => true])->assertSuccessful();
        $this->import([])->assertSuccessful();
        $this->assertSame(1, InvoicePayment::query()->count());
        $this->assertSame(2, InvoiceReminder::query()->count());
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->import(['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, InvoicePayment::query()->count());
        $this->assertFalse((new Settings)->isStored('paymentReminders'));
    }

    /** @param  array<string, mixed>  $options */
    private function import(array $options): PendingCommand
    {
        $command = $this->artisan('factuurbetalingen:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
