<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\LegacyInvoiceImporter;
use App\Domains\Settings\Settings;
use App\Support\Legacy\LegacyLinks;
use App\Support\Legacy\LegacySchema;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\Support\OrderRows;
use Tests\TestCase;

/**
 * Taking over the invoices of the old app: a copy of the tables the importer reads is made in a second schema.
 */
final class LegacyInvoiceImportTest extends TestCase
{
    use OrderRows;
    use RefreshDatabase;

    private const string TENANT = '0193a1c2-0000-7000-8000-000000000001';

    private const string FINAL = '0193a1c2-0000-7000-8000-0000000000f1';

    private const string CREDIT = '0193a1c2-0000-7000-8000-0000000000f2';

    private const string DRAFT = '0193a1c2-0000-7000-8000-0000000000f3';

    protected function setUp(): void
    {
        parent::setUp();
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA legacy_hub;
            CREATE TABLE legacy_hub.tenants (id uuid, parent_id uuid, environment text, created_at timestamptz);
            CREATE TABLE legacy_hub.invoices (id uuid, tenant_id uuid, number text, status text, kind text, credit_of uuid, customer_id uuid, customer_name text,
                work_order_id uuid, quote_id uuid, invoice_date date, due_date date, subtotal double precision, vat_total double precision, total double precision,
                data jsonb, stock_booked int, finalized_at timestamptz, paid_at timestamptz, credited_at timestamptz, exported_at timestamptz, debtor_id uuid,
                shop_order_id text, sent_at timestamptz, sent_to text, send_error text, archived_at timestamptz, created_at timestamptz, updated_at timestamptz);
            SQL);
        $ids = ['{t}' => self::TENANT, '{f}' => self::FINAL, '{c}' => self::CREDIT, '{d}' => self::DRAFT];
        // @phpstan-ignore argument.type (the statement is built from fixed test constants)
        DB::unprepared(strtr(<<<'SQL'
            INSERT INTO legacy_hub.tenants VALUES ('{t}', NULL, 'live', now());
            INSERT INTO legacy_hub.invoices (id, tenant_id, number, status, kind, credit_of, customer_name, invoice_date, due_date, subtotal, vat_total, total, data,
                stock_booked, finalized_at, paid_at, shop_order_id, created_at, updated_at) VALUES
                ('{f}', '{t}', 'F2025-0007', 'betaald', 'factuur', NULL, 'Jan Tuin', '2025-11-03', '2025-11-17', 100, 21, 121,
                    '{"customer":{"name":"Jan Tuin","email":"jan@example.com"},"lines":[{"description":"Sproeier","qty":2,"price":50,"vat":21,"group":"producten"}]}',
                    1, now(), now(), 'web:0193a1c2-0000-7000-8000-0000000000aa', now() - interval '2 days', now()),
                ('{c}', '{t}', 'F2025-0008', 'definitief', 'credit', '{f}', 'Jan Tuin', '2025-11-04', '2025-11-18', -50, -10.5, -60.5,
                    '{"customer":{"name":"Jan Tuin"},"lines":[{"description":"Sproeier","qty":-1,"price":50,"vat":21}]}',
                    0, now(), NULL, NULL, now() - interval '1 day', now()),
                ('{d}', '{t}', NULL, 'concept', 'factuur', NULL, 'Piet', '2025-12-01', '2025-12-15', 0, 0, 0,
                    '{"customer":{"name":"Piet"},"lines":[{"description":"Aanleg","qty":1.5,"price":45,"vat":21,"group":"arbeid"}]}',
                    0, NULL, NULL, NULL, now(), now());
            UPDATE legacy_hub.invoices SET archived_at = '2025-12-20 10:00:00+00' WHERE id = '{f}';
            SQL, $ids));
    }

    public function test_import_keeps_ids_numbers_and_stored_totals(): void
    {
        $counts = app(LegacyInvoiceImporter::class)->run(DB::connection(), 'legacy_hub');

        $this->assertSame(3, $counts['invoices_created']);
        $this->assertSame(3, $counts['lines_created']);

        $final = Invoice::query()->with('lines')->findOrFail(self::FINAL);
        $this->assertSame('F2025-0007', $final->number);
        $this->assertSame(7, $final->number_sequence);
        $this->assertSame(Invoice::PAID, $final->status);
        // An archived invoice of the old app stays archived.
        $this->assertNotNull($final->archived_at);
        $this->assertNull(Invoice::query()->findOrFail(self::DRAFT)->archived_at);
        $this->assertSame(12100, $final->total_cents);
        $this->assertSame(200, $final->lines->firstOrFail()->quantity_hundredths);
        // The webshop order is not here yet: the link waits and the order's importer fills it (Melding: TAK-0199).
        $this->assertNull($final->web_order_id);
        $this->webOrderRow('0193a1c2-0000-7000-8000-0000000000aa');
        $this->assertSame(1, LegacyLinks::restore(new LegacySchema('legacy_hub'), self::TENANT, app(Tenancy::class)->id()));
        $this->assertSame('0193a1c2-0000-7000-8000-0000000000aa', $final->refresh()->web_order_id);

        $credit = Invoice::query()->findOrFail(self::CREDIT);
        $this->assertSame(self::FINAL, $credit->credit_of_id);
        $this->assertSame(-6050, $credit->total_cents);

        $draft = Invoice::query()->with('lines')->findOrFail(self::DRAFT);
        $this->assertNull($draft->number);
        $this->assertSame(6750, $draft->excl_cents);
        $this->assertSame('arbeid', $draft->lines->firstOrFail()->revenue_group);

        // Running again changes nothing.
        $again = app(LegacyInvoiceImporter::class)->run(DB::connection(), 'legacy_hub');
        $this->assertSame(0, $again['invoices_created']);
        $this->assertSame(3, $again['invoices_existing']);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $counts = app(LegacyInvoiceImporter::class)->run(DB::connection(), 'legacy_hub', true);

        $this->assertSame(3, $counts['invoices_created']);
        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_command_without_a_connection_fails_clearly(): void
    {
        config(['database.connections.legacy' => null]);

        $this->assertSame(1, Artisan::call('facturen:import-oud'));
        $this->assertStringContainsString('Geef --url', Artisan::output());
    }

    public function test_first_start_waits_for_the_customers_then_runs_once(): void
    {
        config(['database.legacy_schema' => 'legacy_hub']);
        $settings = new Settings;

        $this->auto()->assertSuccessful()->expectsOutputToContain('wacht tot de klanten');
        $this->assertSame(0, Invoice::query()->count());
        $this->assertFalse($settings->isStored('invoicesImport'));

        $settings->set('customersImport', ['at' => '2026-12-12T10:00:00+00:00']);
        $this->auto()->assertSuccessful();
        $this->assertSame(3, Invoice::query()->count());
        $this->assertSame(3, (new Settings)->array('invoicesImport')['invoices_created'] ?? null);

        Invoice::query()->whereKey(self::DRAFT)->delete();
        $this->auto()->assertSuccessful();
        $this->assertSame(2, Invoice::query()->count());
    }

    private function auto(): PendingCommand
    {
        $command = $this->artisan('facturen:import-oud', ['--auto' => true]);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
