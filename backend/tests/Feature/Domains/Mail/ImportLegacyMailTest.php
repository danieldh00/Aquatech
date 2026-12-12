<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Mail\LegacyMailImport;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** mail:import-oud reads a fake old schema in the same transaction as the test, so nothing is left behind. */
final class ImportLegacyMailTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string MASTER_HEX = '00112233445566778899aabbccddeeff00112233445566778899aabbccddeeff';

    /** Sealed by the old app's vault (Node) with MASTER_HEX for this tenant and key: proves the formats match. */
    private const string SEALED_BY_NODE = 'v1:_fymXZuj50Vsjlzs:x0HLHj43lzkspe48b4KMYA:DBc0RVmkPLUD9Bjh5rBMNZYMhLU';

    private string $keyFile;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::statement('create schema oude_app_test');
        DB::statement('create table oude_app_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz)');
        DB::statement('create table oude_app_test.settings (tenant_id uuid, key text, value text)');
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        $this->oldSetting('mailServer', [
            'mode' => 'graph', 'graphTenantId' => 'aquatech.onmicrosoft.com', 'graphClientId' => '0193a1c2-7d4e-7f00-8a00-00000000c001',
            'from' => 'AquaTech Service <info@example.nl>',
        ]);
        $this->oldSetting('mailGraphSecret', ['enc' => self::SEALED_BY_NODE]);
        $this->keyFile = (string) tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($this->keyFile, self::MASTER_HEX."\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
        parent::tearDown();
    }

    public function test_dry_run_reads_everything_and_stores_nothing(): void
    {
        $this->import(['--dry-run' => true, '--sleutelbestand' => $this->keyFile])->assertSuccessful()
            ->expectsOutputToContain('gevonden en leesbaar')->expectsOutputToContain('Proefrun');

        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_imports_ids_sender_and_the_secret_of_the_old_vault(): void
    {
        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful()->expectsOutputToContain('Opgeslagen');

        $settings = new Settings;
        $this->assertSame('aquatech.onmicrosoft.com', $settings->string('mailGraphTenantId'));
        $this->assertSame('0193a1c2-7d4e-7f00-8a00-00000000c001', $settings->string('mailGraphClientId'));
        $this->assertSame('info@example.nl', $settings->string('mailSender'));
        $this->assertSame('geheim-van-graph-123', $settings->string('mailGraphSecret'));
        $stored = DB::table('settings')->where('key', 'mailGraphSecret')->value('value');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('geheim-van-graph-123', $stored);
    }

    public function test_without_key_file_the_ids_are_stored_and_the_secret_is_reported(): void
    {
        $this->import([])->assertSuccessful()->expectsOutputToContain('geef --sleutelbestand');

        $settings = new Settings;
        $this->assertSame('info@example.nl', $settings->string('mailSender'));
        $this->assertFalse($settings->isStored('mailGraphSecret'));
    }

    public function test_a_wrong_master_key_does_not_open_the_secret(): void
    {
        file_put_contents($this->keyFile, str_repeat('ab', 32));

        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful()->expectsOutputToContain('niet te ontsleutelen');
        $this->assertFalse((new Settings)->isStored('mailGraphSecret'));
    }

    public function test_smtp_in_the_old_app_stores_nothing(): void
    {
        DB::table('oude_app_test.settings')->where('key', 'mailServer')->update(['value' => json_encode(['mode' => 'smtp', 'host' => 'smtp.example.nl'])]);

        $this->import(['--sleutelbestand' => $this->keyFile])->assertFailed()->expectsOutputToContain('niet via Microsoft Graph');
        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_seal_and_open_round_trip_and_a_bad_key_file_is_refused(): void
    {
        $key = LegacyMailImport::parseMasterKey(base64_encode(str_repeat('k', 32)));
        $this->assertSame('tekst', LegacyMailImport::open(LegacyMailImport::seal('tekst', $key, 'a:b'), $key, 'a:b'));
        $this->assertNull(LegacyMailImport::open(LegacyMailImport::seal('tekst', $key, 'a:b'), $key, 'a:c'));

        file_put_contents($this->keyFile, 'te-kort');
        $this->import(['--sleutelbestand' => $this->keyFile])->assertFailed();
    }

    public function test_auto_at_first_start_takes_over_once_with_the_key_from_the_environment(): void
    {
        config(['database.legacy_master_key_file' => $this->keyFile]);

        $this->import(['--auto' => true])->assertSuccessful();
        $settings = new Settings;
        $this->assertSame('geheim-van-graph-123', $settings->string('mailGraphSecret'));
        $this->assertSame('imported', $settings->array('mailImport')['secret'] ?? null);

        // A later start changes nothing, also when the administrator has changed the mail since.
        $settings->set('mailSender', 'nieuw@example.nl');
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame('nieuw@example.nl', (new Settings)->string('mailSender'));

        $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/mail')->assertOk()
            ->assertJsonPath('source', 'settings')->assertJsonPath('import.complete', true)->assertJsonPath('import.secret', 'imported');
    }

    public function test_auto_never_fails_the_start_and_runs_only_once(): void
    {
        config(['database.legacy_master_key_file' => $this->keyFile]);
        DB::table('oude_app_test.settings')->where('key', 'mailServer')->update(['value' => json_encode(['mode' => 'smtp'])]);

        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertFalse((new Settings)->array('mailImport')['tenant'] ?? true);

        config(['database.legacy_schema' => 'bestaat_niet']);
        $this->import(['--auto' => true])->assertSuccessful();
    }

    public function test_auto_skips_when_the_mail_is_already_set_here(): void
    {
        $settings = new Settings;
        foreach (['mailGraphTenantId' => 'eigen.example', 'mailGraphClientId' => '0193a1c2-7d4e-7f00-8a00-00000000c009', 'mailSender' => 'eigen@example.nl', 'mailGraphSecret' => 'eigen-geheim'] as $key => $value) {
            $settings->set($key, $value);
        }

        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame('eigen@example.nl', (new Settings)->string('mailSender'));
        $this->assertFalse((new Settings)->isStored('mailImport'));
    }

    public function test_without_old_schema_nothing_happens(): void
    {
        config(['database.legacy_schema' => 'bestaat_niet']);

        $this->import([])->assertSuccessful()->expectsOutputToContain('Geen oude database');
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function oldSetting(string $key, array $value): void
    {
        DB::table('oude_app_test.settings')->insert(['tenant_id' => self::OLD_TENANT, 'key' => $key, 'value' => json_encode($value)]);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options): PendingCommand
    {
        $command = $this->artisan('mail:import-oud', $options);
        assert($command instanceof PendingCommand);

        return $command;
    }
}
