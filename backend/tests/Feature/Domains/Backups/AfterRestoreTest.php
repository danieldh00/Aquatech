<?php

namespace Tests\Feature\Domains\Backups;

use App\Domains\Backups\KeyProof;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Tenancy\Tenancy;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/** What a restore left behind, and the proof that the app key opens the data (Melding: TAK-0539). */
final class AfterRestoreTest extends TestCase
{
    use RefreshDatabase;

    private const string PREVIOUS = 'hub_voor_herstel_20261228_101500';

    private string $status;

    protected function setUp(): void
    {
        parent::setUp();
        $this->status = sys_get_temp_dir().'/after-restore-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->status);
        config(['filesystems.update_status' => $this->status, 'filesystems.update_request' => $this->status]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->status);
        parent::tearDown();
    }

    public function test_the_comparison_is_for_beheer_and_empty_without_a_restore(): void
    {
        $this->getJson('/api/admin/backups/restore/loss')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/admin/backups/restore/loss')->assertForbidden();
        $this->get('/api/admin/backups/restore/loss/export')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups/restore/loss')->assertOk()->assertExactJson(['report' => null]);
        $this->getJson('/api/admin/backups/restore/loss/export')->assertNotFound();
        // The status names a schema that is cleaned up after seven days.
        $this->restored();
        $this->getJson('/api/admin/backups/restore/loss')->assertOk()->assertExactJson(['report' => null]);
    }

    public function test_it_lists_what_exists_only_in_the_data_from_before_the_restore(): void
    {
        $tenant = app(Tenancy::class)->id();
        $this->previousSchema(['web_orders', 'web_order_payments', 'invoice_payments', 'invoices', 'quotes', 'stock_movements', 'articles', 'customers']);
        $this->restored();
        $kept = ['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'name' => 'Klant die bleef', 'created_at' => now(), 'updated_at' => now()];
        $erased = (string) Str::uuid();
        DB::table('customers')->insert([$kept, [...$kept, 'id' => $erased, 'name' => 'Gewiste Klant']]);
        DB::table(self::PREVIOUS.'.customers')->insert([[...$kept, 'anonymized_at' => null], [...$kept, 'id' => $erased, 'name' => 'Gewist', 'anonymized_at' => now()]]);
        $order = ['tenant_id' => $tenant, 'name' => 'Jan Tuin', 'total_incl_cents' => 12100, 'created_at' => '2026-12-28 09:00:00+00'];
        DB::table(self::PREVIOUS.'.web_orders')->insert([
            ['id' => (string) Str::uuid(), 'number' => 'W2026-0042', ...$order],
            ['id' => (string) Str::uuid(), 'number' => 'W2026-0043', ...$order, 'tenant_id' => (string) Str::uuid()],
        ]);
        DB::table(self::PREVIOUS.'.web_order_payments')->insert([
            ['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'provider_id' => 'tr_betaald', 'status' => 'paid', 'amount_cents' => 12100, 'created_at' => now()],
            ['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'provider_id' => 'tr_open', 'status' => 'open', 'amount_cents' => 500, 'created_at' => now()],
        ]);
        DB::table(self::PREVIOUS.'.invoice_payments')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'provider_id' => 'tr_factuur', 'status' => 'betaald', 'amount_cents' => 5000, 'created_at' => now()]);
        DB::table(self::PREVIOUS.'.invoices')->insert([
            ['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'number' => 'F2026-0101', 'status' => 'definitief', 'customer_name' => 'Jan Tuin', 'total_cents' => 5000, 'created_at' => now()],
            ['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'number' => null, 'status' => 'concept', 'customer_name' => 'Concept', 'total_cents' => 1, 'created_at' => now()],
        ]);
        DB::table(self::PREVIOUS.'.quotes')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'number' => 'O2026-0007', 'status' => 'akkoord', 'customer_name' => 'Jan Tuin', 'total_cents' => 9000, 'responded_at' => now()]);
        $article = (string) Str::uuid();
        DB::table(self::PREVIOUS.'.articles')->insert(['id' => $article, 'tenant_id' => $tenant, 'code' => 'PVC-25', 'name' => 'Buis']);
        DB::table(self::PREVIOUS.'.stock_movements')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'article_id' => $article, 'kind' => 'ontvangst', 'quantity' => '12', 'created_at' => now()]);

        $this->actingAs(User::factory()->admin()->create());
        $answer = $this->getJson('/api/admin/backups/restore/loss')->assertOk();
        $kinds = array_column((array) $answer->json('report.kinds'), null, 'key');
        $this->assertSame(['bestellingen' => 1, 'betalingen-bestellingen' => 1, 'betalingen-facturen' => 1, 'facturen' => 1, 'offertes' => 1, 'voorraad' => 1, 'gewiste-klanten' => 1], array_column($kinds, 'count', 'key'));
        $this->assertSame('W2026-0042', data_get($kinds, 'bestellingen.rows.0.label'));
        $this->assertSame(12100, data_get($kinds, 'bestellingen.rows.0.amount_cents'));
        $this->assertSame('2026-12-28T09:00:00+00:00', data_get($kinds, 'bestellingen.rows.0.at'));
        $this->assertSame('tr_betaald', data_get($kinds, 'betalingen-bestellingen.rows.0.label'));
        $this->assertSame('PVC-25', data_get($kinds, 'voorraad.rows.0.label'));
        $this->assertSame('ontvangst 12', data_get($kinds, 'voorraad.rows.0.detail'));
        $this->assertSame('Gewiste Klant', data_get($kinds, 'gewiste-klanten.rows.0.label'));

        $book = (new XlsxReader)->read((string) $this->get('/api/admin/backups/restore/loss/export')->assertOk()->getContent());
        $this->assertSame('Bestellingen', $book['rows'][0]['cells'][0] ?? null);
    }

    public function test_the_key_proof_opens_only_with_the_key_it_was_made_with(): void
    {
        $this->assertSame(0, Artisan::call('back-ups:sleutelproef', ['--controleren' => true]));
        $this->assertSame('ontbreekt', trim(Artisan::output()));
        Artisan::call('back-ups:sleutelproef');
        $this->assertSame(0, Artisan::call('back-ups:sleutelproef', ['--controleren' => true]));
        $this->assertSame('open', trim(Artisan::output()));
        $stored = (new Settings)->array('backupKeyProof');
        Artisan::call('back-ups:sleutelproef');
        $this->assertSame($stored, (new Settings)->array('backupKeyProof'), 'a proof that opens stays as it is');

        Crypt::swap(new Encrypter(str_repeat('x', 32), 'AES-256-CBC'));
        $this->assertSame(1, Artisan::call('back-ups:sleutelproef', ['--controleren' => true]));
        $this->assertSame('dicht', trim(Artisan::output()));

        // Pasted without "base64:": the wrong length, so there is not even an encrypter.
        config(['app.key' => base64_encode(str_repeat('k', 32))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        $this->assertSame(1, Artisan::call('back-ups:sleutelproef', ['--controleren' => true]));
        $this->assertSame('dicht', trim(Artisan::output()));
    }

    public function test_the_overview_shows_both_fingerprints_and_never_a_key(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        $expected = substr(hash('sha256', 'base64:'.base64_encode(str_repeat('k', 32))), 0, 12);
        $this->assertSame($expected, KeyProof::fingerprint());
        file_put_contents($this->status.'/back-ups.json', '{"chains":[],"last":null,"master_key":"0123456789ab"}');
        $this->actingAs(User::factory()->admin()->create());
        $answer = $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('host.keys', ['master' => '0123456789ab', 'app' => $expected]);
        $this->assertStringNotContainsString(base64_encode(str_repeat('k', 32)), (string) $answer->getContent());
        file_put_contents($this->status.'/back-ups.json', '{"master_key":"<b>geen</b>"}');
        $this->getJson('/api/admin/backups')->assertJsonPath('host.keys.master', '');
    }

    private function restored(): void
    {
        file_put_contents($this->status.'/herstel.json', json_encode([
            'state' => 'geslaagd', 'step' => 'klaar', 'backup' => 'hub-20261228-013000.dump.enc', 'finished_at' => '2026-12-28T09:20:00Z', 'previous_schema' => self::PREVIOUS,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Copies of the tables without their rules, so a test row holds only what matters.
     *
     * @param  list<string>  $tables
     */
    private function previousSchema(array $tables): void
    {
        DB::statement('CREATE SCHEMA '.self::PREVIOUS);
        foreach ($tables as $table) {
            DB::statement('CREATE TABLE '.self::PREVIOUS.".{$table} AS SELECT * FROM {$table} WITH NO DATA");
        }
    }
}
