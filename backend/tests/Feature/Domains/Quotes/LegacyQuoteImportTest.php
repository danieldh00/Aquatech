<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Mail\LegacyMailImport;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteLine;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * offertes:import-oud reads a fake old schema: ids, numbers, status, answer and lines come along, euros become cents,
 * the link the customer already has keeps working (and with the old master key staff can show it again), the company
 * profile and settings come along when empty, and a second run changes nothing.
 */
final class LegacyQuoteImportTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f201';

    private const string QUOTE = '0193a1c2-7d4e-7f00-8a00-00000000f202';

    private const string DRAFT = '0193a1c2-7d4e-7f00-8a00-00000000f203';

    private const string MASTER_HEX = '00112233445566778899aabbccddeeff00112233445566778899aabbccddeeff';

    private const string TOKEN = 'abcdefghijklmnopqrstuvwxyz012345';

    private string $keyFile;

    protected function setUp(): void
    {
        parent::setUp();
        $master = (string) hex2bin(self::MASTER_HEX);
        config(['database.legacy_schema' => 'oude_offertes_test']);
        DB::statement('create schema oude_offertes_test');
        DB::statement('create table oude_offertes_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz)');
        DB::statement('create table oude_offertes_test.settings (tenant_id uuid, key text, value text)');
        DB::statement('create table oude_offertes_test.quotes (id uuid, tenant_id uuid, owner_id uuid, plan_id text, number text, status text, title text, customer text,
            total_excl numeric, total_incl numeric, data jsonb, created_at timestamptz, updated_at timestamptz, deleted_at timestamptz, customer_id uuid,
            share_hash text, share_token text, share_url text, shared_at timestamptz, viewed_at timestamptz, last_viewed_at timestamptz, view_count int,
            sent_at timestamptz, sent_to text, responded_at timestamptz, acceptance jsonb, archived_at timestamptz)');
        DB::table('oude_offertes_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        DB::table('oude_offertes_test.settings')->insert([
            ['tenant_id' => self::OLD_TENANT, 'key' => 'quoteProfile', 'value' => (string) json_encode(['companyName' => 'AquaTech Service', 'iban' => 'NL00TEST0123456789', 'hourlyRate' => 62.5, 'validDays' => 21, 'numberPrefix' => 'OF-'])],
            ['tenant_id' => self::OLD_TENANT, 'key' => 'depositInvoice', 'value' => (string) json_encode(['enabled' => false])],
        ]);
        $lines = [
            ['id' => 'r1', 'section' => 'materiaal', 'code' => 'KBI.20.12', 'description' => 'Sproeier', 'qty' => 2, 'unit' => 'st', 'price' => 12.5, 'vat' => 21, 'note' => 'intern'],
            ['id' => 'r2', 'section' => 'arbeid', 'description' => 'Aanleg', 'qty' => 1.5, 'unit' => 'uur', 'price' => 55, 'vat' => 21],
            ['id' => 'r3', 'section' => 'materiaal', 'description' => 'Regensensor', 'qty' => 1, 'unit' => 'st', 'price' => 20, 'vat' => 21, 'optional' => true, 'selected' => true],
        ];
        $base = ['tenant_id' => self::OLD_TENANT, 'owner_id' => null, 'plan_id' => null, 'customer' => 'Jan Tuin', 'created_at' => '2026-11-01T09:00:00Z',
            'updated_at' => '2026-11-02T09:00:00Z', 'deleted_at' => null, 'customer_id' => null, 'share_url' => null, 'shared_at' => null, 'viewed_at' => null,
            'last_viewed_at' => null, 'view_count' => 0, 'sent_at' => null, 'sent_to' => null, 'responded_at' => null, 'acceptance' => null, 'archived_at' => null,
            'share_hash' => null, 'share_token' => null];
        DB::table('oude_offertes_test.quotes')->insert([
            [...$base, 'id' => self::QUOTE, 'number' => 'OF-2026-0007', 'status' => 'akkoord', 'title' => 'Achtertuin', 'total_excl' => 127.5, 'total_incl' => 154.28,
                'data' => (string) json_encode(['title' => 'Achtertuin', 'date' => '2026-11-01', 'validUntil' => '2026-12-01', 'customer' => ['name' => 'Jan Tuin', 'email' => 'jan@example.com'],
                    'deposit' => ['on' => true, 'type' => 'pct', 'pct' => 25], 'paymentDays' => 14, 'lines' => $lines]),
                'share_hash' => hash('sha256', self::TOKEN), 'share_token' => LegacyMailImport::seal(self::TOKEN, $master, self::OLD_TENANT.':offertelink:'.self::QUOTE),
                'shared_at' => '2026-11-01T10:00:00Z', 'sent_at' => '2026-11-01T10:00:00Z', 'sent_to' => 'jan@example.com', 'responded_at' => '2026-11-03T10:00:00Z',
                'acceptance' => (string) json_encode(['answer' => 'akkoord', 'name' => 'Jan Tuin', 'at' => '2026-11-03T10:00:00Z', 'via' => 'link', 'options' => ['r3'], 'totalExcl' => 127.5, 'totalIncl' => 154.28])],
            [...$base, 'id' => self::DRAFT, 'number' => 'OF-2026-0008', 'status' => 'concept', 'title' => 'Voortuin', 'total_excl' => 0, 'total_incl' => 0,
                'data' => (string) json_encode(['title' => 'Voortuin', 'lines' => []])],
        ]);
        $this->keyFile = (string) tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($this->keyFile, self::MASTER_HEX."\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
        parent::tearDown();
    }

    public function test_dry_run_stores_nothing(): void
    {
        $this->import(['--dry-run' => true])->assertSuccessful()->expectsOutputToContain('Proefrun');
        $this->assertSame(0, Quote::query()->count());
    }

    public function test_quotes_lines_answer_settings_and_link_come_along(): void
    {
        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful();

        $quote = Quote::query()->select(Quote::COLUMNS)->findOrFail(self::QUOTE);
        $this->assertSame('OF-2026-0007', $quote->number);
        $this->assertSame(Quote::ACCEPTED, $quote->status);
        $this->assertTrue($quote->isLocked());
        $this->assertSame(15428, $quote->total_cents);
        $this->assertSame(2500, $quote->deposit_bp);
        $this->assertSame(14, $quote->payment_days);
        $this->assertSame(['r1', 'r2', 'r3'], QuoteLine::query()->where('quote_id', self::QUOTE)->orderBy('position')->pluck('line_key')->all());
        $this->assertSame(1250, QuoteLine::query()->where('quote_id', self::QUOTE)->where('line_key', 'r1')->value('unit_price_cents'));
        $this->assertSame(15428, ($quote->acceptance ?? [])['total_cents'] ?? null);
        $this->assertSame(2, Quote::query()->count());

        $settings = app(Settings::class);
        $this->assertSame('AquaTech Service', $settings->array('quoteProfile')['companyName'] ?? null);
        $this->assertSame(6250, $settings->array('quoting')['hourly_rate_cents'] ?? null);
        $this->assertFalse($settings->array('quoting')['deposit_invoice'] ?? true);

        // The link the customer has still works, and staff see it again.
        $this->getJson('/api/public/quote', ['X-Offerte-Token' => self::TOKEN])->assertOk()->assertJsonPath('number', 'OF-2026-0007')
            ->assertJsonPath('can_respond', false)->assertJsonMissingPath('lines.0.note');
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/quotes/'.self::QUOTE)->assertOk()->assertJsonPath('share.url', fn (?string $url): bool => $url !== null && str_ends_with($url, '#t='.self::TOKEN));

        // Again: nothing changes.
        $this->import([])->assertSuccessful();
        $this->assertSame(2, Quote::query()->count());
    }

    public function test_auto_waits_for_the_invoices_and_runs_once(): void
    {
        $this->import(['--auto' => true])->assertSuccessful()->expectsOutputToContain('wacht');
        $this->assertSame(0, Quote::query()->count());

        app(Settings::class)->set('invoicesImport', ['at' => now()->toIso8601String()]);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(2, Quote::query()->count());
        $this->assertTrue(app(Settings::class)->isStored('quotesImport'));
        // Without the old key the link still works for the customer, but staff cannot show it.
        $this->assertNull(Quote::query()->whereKey(self::QUOTE)->value('share_token_sealed'));
        $this->getJson('/api/public/quote', ['X-Offerte-Token' => self::TOKEN])->assertOk();
    }

    /**
     * Start de importopdracht als PendingCommand.
     *
     * @param  array<string, mixed>  $options
     */
    private function import(array $options): PendingCommand
    {
        $command = $this->artisan('offertes:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
