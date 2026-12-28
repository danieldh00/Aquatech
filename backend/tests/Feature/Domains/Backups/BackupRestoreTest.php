<?php

namespace Tests\Feature\Domains\Backups;

use App\Domains\Archive\ArchiveKind;
use App\Domains\Backups\BackupHost;
use App\Domains\Backups\DriveClient;
use App\Domains\Backups\DriveFetch;
use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\Jobs\FetchDriveBackupJob;
use App\Domains\Backups\RecordRestore;
use App\Domains\Monitoring\MonitoringChecks;
use App\Domains\Monitoring\MonitoringSettings;
use App\Domains\Settings\Settings;
use App\Domains\Quotes\Quote;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Restoring backups and the restore test (ADR 0156): the schedule and requests go as files to the host (servertaak
 * 0009), uploads arrive in pieces, Drive backups are fetched in the queue, single records come back from the
 * read-only source schema, and the full-system restore test shows its timed steps and history. The host is not
 * there: the tests write its status files themselves.
 */
final class BackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    private string $base;

    private string $status;

    private string $request;

    private string $dumps;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->base = sys_get_temp_dir().'/backup-restore-test-'.bin2hex(random_bytes(4));
        $this->status = $this->base.'/status';
        $this->request = $this->base.'/request';
        $this->dumps = $this->base.'/backups';
        File::ensureDirectoryExists($this->status);
        File::ensureDirectoryExists($this->request.'/herstelbestanden');
        File::ensureDirectoryExists($this->dumps);
        config(['filesystems.update_status' => $this->status, 'filesystems.update_request' => $this->request, 'filesystems.server_backups' => $this->dumps]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);
        parent::tearDown();
    }

    public function test_everything_needs_login_and_beheer(): void
    {
        $this->putJson('/api/admin/backups/schedule', [])->assertUnauthorized();
        $this->postJson('/api/admin/backups/restore', [])->assertUnauthorized();
        $this->getJson('/api/admin/backups/records')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->putJson('/api/admin/backups/schedule', BackupHost::DEFAULT_SCHEDULE)->assertForbidden();
        $this->postJson('/api/admin/backups/run', ['kind' => 'volledig'])->assertForbidden();
        $this->postJson('/api/admin/backups/restore-test/run')->assertForbidden();
        $this->getJson('/api/admin/backups/restore/sources')->assertForbidden();
        $this->postJson('/api/admin/backups/restore/uploads', ['size' => 10])->assertForbidden();
        $this->postJson('/api/admin/backups/restore', ['source' => 'server', 'name' => 'x', 'password' => 'password', 'confirm' => 'TERUGZETTEN'])->assertForbidden();
        $this->postJson('/api/admin/backups/records/open', [])->assertForbidden();
        $this->getJson('/api/admin/backups/records/klanten')->assertForbidden();
        $this->postJson('/api/admin/backups/records/klanten/'.Str::uuid(), ['password' => 'password'])->assertForbidden();
        $this->assertFileDoesNotExist($this->request.'/back-up-aanvraag.json');
    }

    public function test_host_steps_are_refused_once_a_second_organisation_exists(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Tenant::query()->create(['name' => 'Tweede organisatie']);
        $this->putJson('/api/admin/backups/schedule', BackupHost::DEFAULT_SCHEDULE)->assertForbidden()->assertJsonPath('code', 'platform_only');
        $this->postJson('/api/admin/backups/run', ['kind' => 'volledig'])->assertForbidden()->assertJsonPath('code', 'platform_only');
        $this->postJson('/api/admin/backups/restore-test/run')->assertForbidden()->assertJsonPath('code', 'platform_only');
        $this->postJson('/api/admin/backups/restore/uploads', ['size' => 10])->assertForbidden();
        $this->putJson('/api/admin/backups/restore/uploads/'.Str::uuid().'?offset=0')->assertForbidden();
        $this->postJson('/api/admin/backups/restore/drive', ['fileId' => 'x'])->assertForbidden();
        $this->postJson('/api/admin/backups/restore', ['source' => 'server', 'name' => 'x', 'password' => 'password', 'confirm' => 'TERUGZETTEN'])->assertForbidden();
        $this->postJson('/api/admin/backups/records/open', [])->assertForbidden();
        $this->assertFileDoesNotExist($this->request.'/back-up-aanvraag.json');
        $this->assertFileDoesNotExist($this->request.'/back-up-schema.json');
        $this->getJson('/api/admin/backups')->assertOk();
    }

    public function test_the_schedule_has_defaults_and_is_saved_for_the_host(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups')->assertOk()
            ->assertJsonPath('host.configured', true)
            ->assertJsonPath('host.schedule.fullDay', 0)
            ->assertJsonPath('host.schedule.incrementalTime', '02:00')
            ->assertJsonPath('host.schedule.testTime', '04:30');

        $schedule = ['fullDay' => 6, 'fullTime' => '23:30', 'incrementalTime' => '01:15', 'keepChains' => 8, 'testEnabled' => false, 'testDay' => 3, 'testTime' => '05:00'];
        $this->putJson('/api/admin/backups/schedule', $schedule)->assertOk()->assertJsonPath('schedule.keepChains', 8);
        $this->assertSame($schedule, json_decode((string) file_get_contents($this->request.'/back-up-schema.json'), true));
        $this->assertDatabaseHas('audit_log', ['event' => 'backup_schema.ingesteld']);

        // Keeping fewer chains than now asks the password; keeping more does not.
        $this->putJson('/api/admin/backups/schedule', [...$schedule, 'keepChains' => 2])->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->putJson('/api/admin/backups/schedule', [...$schedule, 'keepChains' => 2, 'password' => 'password'])->assertOk()->assertJsonPath('schedule.keepChains', 2);
        $this->putJson('/api/admin/backups/schedule', $schedule)->assertOk();

        $this->putJson('/api/admin/backups/schedule', [...$schedule, 'fullTime' => '25:00', 'keepChains' => 40])
            ->assertUnprocessable()->assertJsonValidationErrors(['fullTime', 'keepChains']);

        file_put_contents($this->request.'/back-up-schema.json', '{"fullDay":9,"fullTime":"x","keepChains":"veel"}');
        $this->getJson('/api/admin/backups')->assertOk()
            ->assertJsonPath('host.schedule.fullDay', 0)
            ->assertJsonPath('host.schedule.fullTime', '02:00')
            ->assertJsonPath('host.schedule.keepChains', 4);
    }

    public function test_without_the_host_link_nothing_is_written(): void
    {
        config(['filesystems.update_status' => '', 'filesystems.update_request' => '']);
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('host.configured', false);
        $this->putJson('/api/admin/backups/schedule', BackupHost::DEFAULT_SCHEDULE)->assertStatus(409)->assertJsonPath('code', 'not_configured');
        $this->postJson('/api/admin/backups/run', ['kind' => 'volledig'])->assertStatus(409)->assertJsonPath('code', 'not_configured');
        $this->postJson('/api/admin/backups/restore/uploads', ['size' => 100])->assertStatus(409);
    }

    public function test_backup_now_and_test_now_go_to_the_host_one_at_a_time(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/backups/run', ['kind' => 'maandelijks'])->assertUnprocessable()->assertJsonValidationErrors('kind');

        $id = $this->stringOf($this->postJson('/api/admin/backups/run', ['kind' => 'volledig'])->assertStatus(202)->json('id'));
        $request = $this->hostRequest();
        $this->assertSame(['back-up-nu', 'volledig', $id], [$request['action'], $request['kind'], $request['id']]);

        $this->postJson('/api/admin/backups/restore-test/run')->assertStatus(409)->assertJsonPath('code', 'busy');
        unlink($this->request.'/back-up-aanvraag.json');
        $this->postJson('/api/admin/backups/restore-test/run')->assertStatus(202);
        $this->assertSame('hersteltest-nu', $this->hostRequest()['action']);

        unlink($this->request.'/back-up-aanvraag.json');
        file_put_contents($this->status.'/herstel.json', json_encode(['state' => 'bezig', 'step' => 'terugzetten', 'started_at' => '2026-12-17T02:00:00Z'], JSON_THROW_ON_ERROR));
        $this->postJson('/api/admin/backups/run', ['kind' => 'incrementeel'])->assertStatus(409)->assertJsonPath('code', 'restoring');
    }

    public function test_the_overview_shows_chains_the_last_run_and_the_last_restore(): void
    {
        file_put_contents($this->status.'/back-ups.json', json_encode([
            'chains' => [
                ['id' => '20261213-020000', 'backups' => [
                    ['id' => '20261213-020000/20261213-020000-volledig', 'kind' => 'volledig', 'made_at' => '2026-12-13T01:00:00Z', 'size' => 9000],
                    ['id' => '20261213-020000/20261214-020000-incrementeel', 'kind' => 'incrementeel', 'made_at' => '2026-12-14T01:00:00Z', 'size' => 300],
                    ['id' => '../../etc/passwd', 'kind' => 'volledig'],
                ]],
                ['id' => 'rommel', 'backups' => []],
            ],
            'last' => ['state' => 'geslaagd', 'message' => 'Incrementele back-up gemaakt.', 'kind' => 'incrementeel', 'seconds' => 41, 'at' => '2026-12-14T01:00:41Z'],
            'summarize_wal' => true,
            'checked_at' => '2026-12-14T09:00:00Z',
        ], JSON_THROW_ON_ERROR));
        file_put_contents($this->status.'/herstel.json', json_encode([
            'state' => 'geslaagd', 'step' => 'klaar', 'source' => 'server', 'backup' => 'hub-20261214-031500.dump.enc',
            'started_at' => '2026-12-14T08:00:00Z', 'finished_at' => '2026-12-14T08:03:10Z', 'message' => 'Teruggezet.',
            'safety_backup' => 'hub-20261214-080000.dump.enc', 'previous_schema' => 'hub_voor_herstel_20261214_080000',
            'steps' => [['name' => 'controleren', 'seconds' => 12, 'ok' => true], ['name' => 'terugzetten', 'seconds' => 140, 'ok' => true]],
        ], JSON_THROW_ON_ERROR));

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups')->assertOk()
            ->assertJsonCount(1, 'host.backups.chains')
            ->assertJsonCount(2, 'host.backups.chains.0.backups')
            ->assertJsonPath('host.backups.chains.0.backups.1.kind', 'incrementeel')
            ->assertJsonPath('host.backups.last.seconds', 41)
            ->assertJsonPath('host.backups.summarize_wal', true)
            ->assertJsonPath('host.restore.state', 'geslaagd')
            ->assertJsonPath('host.restore.previous_schema', 'hub_voor_herstel_20261214_080000')
            ->assertJsonPath('host.restore.steps.1.seconds', 140);
    }

    public function test_a_full_restore_needs_the_word_the_password_and_an_existing_backup(): void
    {
        $this->dump('hub-20261214-031500.dump.enc');
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $body = ['source' => 'server', 'name' => 'hub-20261214-031500.dump.enc', 'password' => 'password', 'confirm' => 'TERUGZETTEN'];

        $this->postJson('/api/admin/backups/restore', [...$body, 'confirm' => 'ja'])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson('/api/admin/backups/restore', [...$body, 'name' => 'hub-20200101-000000.dump.enc'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/admin/backups/restore', [...$body, 'source' => 'keten'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/admin/backups/restore', [...$body, 'password' => 'fout'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseHas('audit_log', ['event' => 'herstel.wachtwoord_fout', 'user_id' => $admin->id]);
        $this->assertFileDoesNotExist($this->request.'/back-up-aanvraag.json');

        $this->postJson('/api/admin/backups/restore', $body)->assertStatus(202);
        $request = $this->hostRequest();
        $this->assertSame(['terugzetten', 'server', 'hub-20261214-031500.dump.enc'], [$request['action'], $request['source'], $request['name']]);
        $this->assertArrayNotHasKey('password', $request);
        $this->assertDatabaseHas('audit_log', ['event' => 'herstel.volledig_gestart', 'user_id' => $admin->id]);
    }

    public function test_a_chain_backup_can_be_chosen_when_the_host_lists_it(): void
    {
        file_put_contents($this->status.'/back-ups.json', json_encode(['chains' => [['id' => '20261213-020000', 'backups' => [
            ['id' => '20261213-020000/20261214-020000-incrementeel', 'made_at' => '2026-12-14T01:00:00Z', 'size' => 300],
        ]]]], JSON_THROW_ON_ERROR));
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/backups/restore', ['source' => 'keten', 'name' => '20261213-020000/20261214-020000-incrementeel', 'password' => 'password', 'confirm' => 'TERUGZETTEN'])
            ->assertStatus(202);
        $this->assertSame('keten', $this->hostRequest()['source']);
    }

    public function test_an_upload_arrives_in_pieces_and_is_checked(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $content = BackupHost::MAGIC.random_bytes(40);

        $this->postJson('/api/admin/backups/restore/uploads', ['size' => 0])->assertUnprocessable();
        $this->postJson('/api/admin/backups/restore/uploads', ['size' => BackupHost::MAX_UPLOAD_BYTES + 1])->assertUnprocessable();

        $wrong = $this->stringOf($this->postJson('/api/admin/backups/restore/uploads', ['size' => 10])->assertCreated()->json('id'));
        $this->call('PUT', '/api/admin/backups/restore/uploads/'.$wrong.'?offset=0', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], 'PK-geen-back-up')
            ->assertUnprocessable();
        $this->assertSame([], glob($this->request.'/herstelbestanden/*'));

        $id = $this->stringOf($this->postJson('/api/admin/backups/restore/uploads', ['size' => strlen($content)])->assertCreated()->json('id'));
        $this->piece($id, 0, substr($content, 0, 20))->assertOk()->assertJsonPath('size', 20);
        $this->piece($id, 0, substr($content, 20))->assertStatus(409)->assertJsonPath('size', 20);
        $this->postJson('/api/admin/backups/restore/uploads/'.$id.'/finish', ['filename' => 'hub.dump.enc', 'size' => strlen($content)])->assertStatus(409)->assertJsonPath('code', 'incomplete');
        $this->piece($id, 20, substr($content, 20))->assertOk();
        $this->postJson('/api/admin/backups/restore/uploads/'.$id.'/finish', ['filename' => 'hub.dump.enc', 'size' => strlen($content), 'hmac' => 'geen-hex'])->assertUnprocessable()->assertJsonValidationErrors('hmac');
        $this->postJson('/api/admin/backups/restore/uploads/'.$id.'/finish', ['filename' => '../../hub-20261214-031500.dump.enc', 'size' => strlen($content), 'hmac' => str_repeat('AB', 32)])
            ->assertCreated()
            ->assertJsonPath('upload.name', $id.'.dump.enc')
            ->assertJsonPath('upload.label', 'hub-20261214-031500.dump.enc')
            ->assertJsonPath('upload.hmac', true);
        $this->assertSame($content, file_get_contents($this->request.'/herstelbestanden/'.$id.'.dump.enc'));
        $this->assertSame(str_repeat('ab', 32)."\n", file_get_contents($this->request.'/herstelbestanden/'.$id.'.dump.enc.hmac'));

        $this->getJson('/api/admin/backups/restore/sources')->assertOk()->assertJsonPath('uploads.0.name', $id.'.dump.enc');
        $this->postJson('/api/admin/backups/restore', ['source' => 'bestand', 'name' => $id.'.dump.enc', 'password' => 'password', 'confirm' => 'TERUGZETTEN'])->assertStatus(202);
        $this->assertSame('bestand', $this->hostRequest()['source']);

        $this->deleteJson('/api/admin/backups/restore/uploads/'.$id.'.dump.enc')->assertNoContent();
        $this->assertSame([], glob($this->request.'/herstelbestanden/*'));
        $this->deleteJson('/api/admin/backups/restore/uploads/'.$id.'.dump.enc')->assertNotFound();
        $this->piece((string) Str::uuid(), 0, $content)->assertNotFound();
        $this->piece('../../etc', 0, $content)->assertNotFound();
    }

    public function test_a_drive_backup_is_fetched_in_the_queue_with_its_hmac(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->connectDrive();
        $this->fakeGoogle([
            'files' => ['files' => [
                ['id' => 'f-dump', 'name' => 'hub-20261214-031500.dump.enc', 'size' => '48', 'sha256Checksum' => 'x'],
                ['id' => 'f-mac', 'name' => 'hub-20261214-031500.dump.enc.hmac', 'size' => '65'],
            ]],
        ]);

        $this->getJson('/api/admin/backups/restore/sources')->assertOk()
            ->assertJsonCount(1, 'drive.files')
            ->assertJsonPath('drive.files.0.id', 'f-dump')
            ->assertJsonPath('drive.files.0.hmac', true);

        $this->postJson('/api/admin/backups/restore/drive', ['file_id' => 'onbekend'])->assertNotFound();
        $this->postJson('/api/admin/backups/restore/drive', ['file_id' => 'f/../x'])->assertUnprocessable();
        $name = $this->stringOf($this->postJson('/api/admin/backups/restore/drive', ['file_id' => 'f-dump'])->assertStatus(202)->json('name'));
        Queue::assertPushed(FetchDriveBackupJob::class, fn (FetchDriveBackupJob $job): bool => $job->fileId === 'f-dump' && $job->hmacId === 'f-mac' && $job->name === $name);
        $this->postJson('/api/admin/backups/restore/drive', ['file_id' => 'f-dump'])->assertStatus(409)->assertJsonPath('code', 'busy');
    }

    public function test_the_fetch_job_keeps_only_an_encrypted_dump(): void
    {
        $this->connectDrive();
        $body = BackupHost::MAGIC.'inhoud';
        $this->fakeGoogle(['f-dump' => $body, 'f-mac' => str_repeat('c', 64)."\n", 'f-zip' => 'PK zip']);
        $fetch = app(DriveFetch::class);

        $name = Str::uuid().'.dump.enc';
        (new FetchDriveBackupJob('f-dump', 'f-mac', $name, 'hub-20261214-031500.dump.enc'))->handle($fetch);
        $this->assertSame('klaar', $fetch->state()['state'] ?? null);
        $this->assertSame($body, file_get_contents($this->request.'/herstelbestanden/'.$name));
        $this->assertSame(str_repeat('c', 64)."\n", file_get_contents($this->request.'/herstelbestanden/'.$name.'.hmac'));
        $this->assertSame('hub-20261214-031500.dump.enc', app(BackupHost::class)->upload($name)['label'] ?? null);

        $other = Str::uuid().'.dump.enc';
        (new FetchDriveBackupJob('f-zip', null, $other, 'iets.zip'))->handle($fetch);
        $this->assertSame('mislukt', $fetch->state()['state'] ?? null);
        $this->assertFileDoesNotExist($this->request.'/herstelbestanden/'.$other);
        $this->assertFileDoesNotExist($this->request.'/herstelbestanden/'.$other.'.deel');
    }

    public function test_records_come_back_from_the_open_source(): void
    {
        $tenant = app(Tenancy::class)->id();
        $customer = (string) Str::uuid();
        $gone = (string) Str::uuid();
        $foreign = (string) Str::uuid();
        $this->openSource(['customers', 'suppliers', 'supplier_contacts']);
        DB::table('customers')->insert(['id' => $customer, 'tenant_id' => $tenant, 'name' => 'Jansen Tuinen', 'email' => 'nieuw@example.test', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('hub_herstelbron.customers')->insert([
            ['id' => $customer, 'tenant_id' => $tenant, 'name' => 'Jansen Tuinen', 'email' => 'oud@example.test', 'created_at' => now(), 'updated_at' => now()],
            ['id' => $gone, 'tenant_id' => $tenant, 'name' => 'Verwijderde Klant', 'email' => 'weg@example.test', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::statement('ALTER TABLE hub_herstelbron.customers DROP CONSTRAINT IF EXISTS customers_tenant_id_foreign');
        DB::table('hub_herstelbron.customers')->insert(['id' => $foreign, 'tenant_id' => (string) Str::uuid(), 'name' => 'Andere Organisatie', 'created_at' => now(), 'updated_at' => now()]);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->getJson('/api/admin/backups/records')->assertOk()->assertJsonPath('available', true)->assertJsonPath('kinds.0.key', 'klanten');
        $this->getJson('/api/admin/backups/records/facturen')->assertNotFound();
        $this->getJson('/api/admin/backups/records/klanten?q=tuinen')->assertOk()
            ->assertJsonCount(1, 'records')->assertJsonPath('records.0.id', $customer)->assertJsonPath('records.0.live', true);
        $this->getJson('/api/admin/backups/records/klanten?q=organisatie')->assertOk()->assertJsonCount(0, 'records');
        $this->getJson('/api/admin/backups/records/klanten?q=%25')->assertOk()->assertJsonCount(0, 'records');

        $this->getJson('/api/admin/backups/records/klanten/'.$customer)->assertOk()
            ->assertJsonPath('record.live', true)
            ->assertJsonPath('record.fields', [['field' => 'email', 'backup' => 'oud@example.test', 'current' => 'nieuw@example.test']]);
        $this->getJson('/api/admin/backups/records/klanten/'.$foreign)->assertNotFound();
        $this->getJson('/api/admin/backups/records/klanten/niet-een-id')->assertNotFound();

        $this->postJson('/api/admin/backups/records/klanten/'.$customer, ['password' => 'fout'])->assertUnprocessable();
        $this->assertSame('nieuw@example.test', DB::table('customers')->where('id', $customer)->value('email'));
        $this->postJson('/api/admin/backups/records/klanten/'.$customer, ['password' => 'password'])->assertOk()->assertJsonPath('created', false);
        $this->assertSame('oud@example.test', DB::table('customers')->where('id', $customer)->value('email'));
        $this->postJson('/api/admin/backups/records/klanten/'.$gone, ['password' => 'password'])->assertOk()->assertJsonPath('created', true);
        $this->assertSame('Verwijderde Klant', DB::table('customers')->where('id', $gone)->value('name'));
        $this->postJson('/api/admin/backups/records/klanten/'.$foreign, ['password' => 'password'])->assertNotFound();
        $this->assertDatabaseMissing('customers', ['id' => $foreign]);
        $this->assertDatabaseHas('audit_log', ['event' => 'herstel.record_teruggezet', 'user_id' => $admin->id]);
    }

    public function test_lines_are_replaced_with_their_record(): void
    {
        $tenant = app(Tenancy::class)->id();
        $supplier = (string) Str::uuid();
        $this->openSource(['customers', 'suppliers', 'supplier_contacts']);
        DB::table('suppliers')->insert(['id' => $supplier, 'tenant_id' => $tenant, 'name' => 'Leverancier BV', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('supplier_contacts')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'supplier_id' => $supplier, 'name' => 'Nieuwe Contact', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('hub_herstelbron.suppliers')->insert(['id' => $supplier, 'tenant_id' => $tenant, 'name' => 'Leverancier BV', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['Piet', 'Klaas'] as $name) {
            DB::table('hub_herstelbron.supplier_contacts')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'supplier_id' => $supplier, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups/records/leveranciers/'.$supplier)->assertOk()
            ->assertJsonPath('record.children.0.backup', 2)
            ->assertJsonPath('record.children.0.current', 1);
        $this->postJson('/api/admin/backups/records/leveranciers/'.$supplier, ['password' => 'password'])->assertOk();
        $this->assertSame(['Klaas', 'Piet'], DB::table('supplier_contacts')->where('supplier_id', $supplier)->orderBy('name')->pluck('name')->all());
    }

    public function test_an_article_comes_back_with_its_old_numbers(): void
    {
        $tenant = app(Tenancy::class)->id();
        $article = (string) Str::uuid();
        $this->openSource(['articles', 'article_aliases', 'article_suppliers', 'article_packagings']);
        $row = ['id' => $article, 'tenant_id' => $tenant, 'code' => 'KBI.20.12', 'name' => 'Knie', 'unit' => 'st', 'created_at' => now(), 'updated_at' => now()];
        DB::table('articles')->insert($row);
        DB::table('hub_herstelbron.articles')->insert($row);
        DB::table('hub_herstelbron.article_aliases')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'article_id' => $article, 'alias' => 'OUD-123', 'kind' => 'oud', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/backups/records/artikelen/'.$article, ['password' => 'password'])->assertOk();
        $this->assertSame(['OUD-123'], DB::table('article_aliases')->where('article_id', $article)->pluck('alias')->all());
    }

    public function test_records_need_an_open_source(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups/records')->assertOk()->assertJsonPath('available', false)->assertJsonPath('source.state', 'dicht');
        $this->getJson('/api/admin/backups/records/klanten')->assertStatus(409)->assertJsonPath('code', 'source_closed');
        $this->postJson('/api/admin/backups/records/klanten/'.Str::uuid(), ['password' => 'password'])->assertStatus(409);

        file_put_contents($this->status.'/herstelbron.json', json_encode(['state' => 'open', 'schema' => 'hub_herstelbron', 'expires_at' => '2020-01-01T00:00:00Z'], JSON_THROW_ON_ERROR));
        $this->getJson('/api/admin/backups/records')->assertOk()->assertJsonPath('source.state', 'dicht');

        $this->dump('hub-20261214-031500.dump.enc');
        $this->postJson('/api/admin/backups/records/open', ['source' => 'server', 'name' => 'hub-20261214-031500.dump.enc'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/admin/backups/records/open', ['source' => 'server', 'name' => 'hub-20261214-031500.dump.enc', 'password' => 'password'])->assertStatus(202);
        $this->assertSame(['bron-openen', 'server'], [$this->hostRequest()['action'], $this->hostRequest()['source']]);
        unlink($this->request.'/back-up-aanvraag.json');
        $this->postJson('/api/admin/backups/records/close')->assertStatus(202);
        $this->assertSame('bron-sluiten', $this->hostRequest()['action']);
    }

    public function test_the_restore_test_shows_its_timed_steps_history_and_a_skipped_run(): void
    {
        $run = static fn (string $state, string $started, int $total): array => [
            'state' => $state, 'trigger' => 'gepland', 'kind' => 'keten', 'started_at' => $started, 'finished_at' => $started,
            'backup_name' => '20261213-020000', 'backup_at' => '2026-12-13T01:00:00Z', 'message' => 'Systeem kaal opgestart.', 'total_seconds' => $total,
            'steps' => [['name' => 'Back-up ophalen en ontsleutelen', 'seconds' => 30, 'ok' => true], ['name' => 'Containers starten tot gezond', 'seconds' => 95, 'ok' => true]],
            'checks' => [['name' => '/up antwoordt', 'ok' => true]],
            'tables' => ['backup' => 120, 'production' => 120], 'migrations' => ['backup' => 400, 'production' => 400],
        ];
        file_put_contents($this->dumps.'/hersteltest.json', json_encode([
            'run' => $run('geslaagd', '2026-12-13T03:30:00Z', 251),
            'history' => [$run('geslaagd', '2026-12-13T03:30:00Z', 251), $run('waarschuwing', '2026-12-06T03:30:00Z', 1100)],
        ], JSON_THROW_ON_ERROR));

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups')->assertOk()
            ->assertJsonPath('restore_test.total_seconds', 251)
            ->assertJsonPath('restore_test.kind', 'keten')
            ->assertJsonPath('restore_test.steps.1.seconds', 95)
            ->assertJsonCount(2, 'restore_test_history')
            ->assertJsonPath('restore_test_history.1.state', 'waarschuwing');

        $book = (new XlsxReader)->read((string) $this->get('/api/admin/backups/restore-test/export')->assertOk()->getContent());
        $this->assertContains('Tijd tot live (blanco tot gezond, incl. database terugzetten)', array_map(static fn (array $row): mixed => $row['cells'][0] ?? null, $book['rows']));
        $this->assertContains('4 min 11 s', array_map(static fn (array $row): mixed => $row['cells'][1] ?? null, $book['rows']));

        file_put_contents($this->dumps.'/hersteltest.json', json_encode(['run' => ['state' => 'overgeslagen', 'started_at' => '2026-12-13T03:30:00Z', 'finished_at' => '2026-12-13T03:30:01Z', 'message' => 'Te weinig vrij geheugen (1200 MB, nodig 2500 MB).']], JSON_THROW_ON_ERROR));
        $check = collect(app(MonitoringChecks::class)->all())->firstWhere('key', 'hersteltest');
        $this->assertIsArray($check);
        $outcome = $check['run'](app(MonitoringSettings::class)->config());
        $this->assertSame('waarschuwing', data_get($outcome, 'severity'));
        $this->assertStringContainsString('overgeslagen', $this->stringOf(data_get($outcome, 'message')));
    }

    /**
     * Makes the read-only source schema with copies of the given tables (empty) and tells the app it is open.
     *
     * @param  list<string>  $tables
     */
    private function openSource(array $tables): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS hub_herstelbron');
        foreach ($tables as $table) {
            DB::statement("CREATE TABLE hub_herstelbron.{$table} (LIKE {$table} INCLUDING DEFAULTS)");
        }
        file_put_contents($this->status.'/herstelbron.json', json_encode([
            'state' => 'open', 'backup' => 'hub-20261214-031500.dump.enc', 'schema' => 'hub_herstelbron',
            'opened_at' => gmdate('Y-m-d\TH:i:s\Z'), 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * The request file the app wrote for the host.
     *
     * @return array<string, mixed>
     */
    private function hostRequest(): array
    {
        $request = json_decode((string) file_get_contents($this->request.'/back-up-aanvraag.json'), true);
        $this->assertIsArray($request);
        $fields = [];
        foreach ($request as $key => $value) {
            $fields[(string) $key] = $value;
        }

        return $fields;
    }

    /** A value from a JSON answer that must be a string. */
    private function stringOf(mixed $value): string
    {
        $this->assertIsString($value);

        return $value;
    }

    /** A server dump the app can see. */
    private function dump(string $name): void
    {
        file_put_contents($this->dumps.'/'.$name, BackupHost::MAGIC.'inhoud');
    }

    /**
     * One upload piece as the browser sends it.
     *
     * @return TestResponse<Response>
     */
    private function piece(string $id, int $offset, string $body): TestResponse
    {
        return $this->call('PUT', '/api/admin/backups/restore/uploads/'.$id.'?offset='.$offset, [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $body);
    }

    /** A connected Drive copy, as after the OAuth round. */
    private function connectDrive(): void
    {
        (new Settings)->set('appPublicUrl', 'https://hub.example.nl/');
        $settings = app(DriveSettings::class);
        $settings->saveConfig(['enabled' => true, 'client_id' => '123-abc.apps.googleusercontent.com', 'keep_days' => 14]);
        $settings->setClientSecret('GOCSPX-geheim');
        $settings->setRefreshToken('refresh-token');
        $settings->saveState(['folder_id' => 'map-1', 'folder_name' => 'AquaTech back-ups']);
    }

    /**
     * A small Google: token, the folder, the list (key `files`) and downloads by file id.
     *
     * @param  array<string, mixed>  $answers
     */
    private function fakeGoogle(array $answers): void
    {
        Http::fake(function (Request $request) use ($answers) {
            $url = $request->url();
            if ($url === DriveClient::TOKEN) {
                return Http::response(['access_token' => 'access-1', 'expires_in' => 3600]);
            }
            if (str_starts_with($url, DriveClient::API.'/files/map-1')) {
                return Http::response(['id' => 'map-1', 'trashed' => false]);
            }
            if (str_starts_with($url, DriveClient::API.'/files?')) {
                $files = $answers['files'] ?? [];

                return Http::response(is_array($files) ? $files : []);
            }
            foreach ($answers as $id => $body) {
                if (is_string($body) && str_starts_with($url, DriveClient::API.'/files/'.$id.'?')) {
                    return Http::response($body);
                }
            }

            return Http::response(['error' => 'onbekend'], 404);
        });
    }

    public function test_an_article_comes_back_with_the_purchase_packs_of_its_suppliers(): void
    {
        $tenant = app(Tenancy::class)->id();
        [$article, $supplier, $link] = $this->articleWithPack($tenant, 'Doos 12');
        $this->openSource(['articles', 'article_aliases', 'article_suppliers', 'article_supplier_packs', 'article_packagings']);
        $this->copyToSource(['articles', 'article_suppliers', 'article_supplier_packs']);
        DB::table('article_supplier_packs')->where('article_supplier_id', $link)->update(['name' => 'Doos 24', 'qty' => 24]);

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups/records/artikelen/'.$article)->assertOk()
            ->assertJsonPath('record.children.2', ['label' => 'inkoopverpakkingen', 'backup' => 1, 'current' => 1]);
        $this->postJson('/api/admin/backups/records/artikelen/'.$article, ['password' => 'password'])->assertOk();
        $this->assertSame(['Doos 12'], DB::table('article_supplier_packs')->where('article_supplier_id', $link)->pluck('name')->all());
        $this->assertSame(1, DB::table('article_suppliers')->where('supplier_id', $supplier)->count());
    }

    public function test_the_purchase_packs_stay_when_the_backup_does_not_have_them(): void
    {
        [$article, , $link] = $this->articleWithPack(app(Tenancy::class)->id(), 'Doos 12');
        $this->openSource(['articles', 'article_aliases', 'article_suppliers', 'article_packagings']);
        $this->copyToSource(['articles', 'article_suppliers']);

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/backups/records/artikelen/'.$article, ['password' => 'password'])->assertOk();
        $this->assertSame(['Doos 12'], DB::table('article_supplier_packs')->where('article_supplier_id', $link)->pluck('name')->all());
    }

    public function test_a_work_order_comes_back_without_its_old_customer_link(): void
    {
        $workOrder = (string) Str::uuid();
        $row = ['id' => $workOrder, 'tenant_id' => app(Tenancy::class)->id(), 'number' => 'WB-2026-0001', 'title' => 'Tuin', 'customer' => '{}', 'data' => '{}', 'customer_name' => 'X', 'created_at' => now(), 'updated_at' => now()];
        DB::table('work_orders')->insert([...$row, 'title' => 'Tuin nieuw', 'share_hash' => str_repeat('b', 64), 'shared_at' => '2026-12-10 10:00:00+00']);
        $this->openSource(['work_orders']);
        DB::table('hub_herstelbron.work_orders')->insert([...$row, 'share_hash' => str_repeat('a', 64), 'share_token' => 'oud', 'shared_at' => '2026-12-01 10:00:00+00', 'appointment' => '[{"answer":"ja"}]']);

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/backups/records/werkorders/'.$workOrder, ['password' => 'password'])->assertOk();
        $restored = DB::table('work_orders')->where('id', $workOrder)->first(['title', 'share_hash', 'share_token', 'appointment']);
        $this->assertSame(['title' => 'Tuin', 'share_hash' => str_repeat('b', 64), 'share_token' => null, 'appointment' => '[]'], (array) $restored);
    }

    public function test_a_quote_answered_while_the_restore_starts_is_not_overwritten(): void
    {
        $quote = (string) Str::uuid();
        $row = ['id' => $quote, 'tenant_id' => app(Tenancy::class)->id(), 'number' => 'OF-1', 'status' => 'verzonden', 'title' => 'Oud', 'customer' => '{}', 'customer_name' => 'X', 'vat_breakdown' => '[]', 'quote_date' => '2026-12-01', 'valid_until' => '2026-12-31', 'created_at' => now(), 'updated_at' => now()];
        DB::table('quotes')->insert([...$row, 'title' => 'Nieuw']);
        $this->openSource(['quotes', 'quote_lines']);
        DB::table('hub_herstelbron.quotes')->insert($row);
        // The customer accepts just before the restore takes the row lock.
        $answered = false;
        DB::listen(static function (QueryExecuted $query) use (&$answered, $quote): void {
            if (! $answered && str_contains($query->sql, 'FOR UPDATE')) {
                $answered = true;
                DB::table('quotes')->where('id', $quote)->update(['acceptance' => '{"name":"X"}']);
            }
        });

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/backups/records/offertes/'.$quote, ['password' => 'password'])->assertStatus(409);
        $this->assertTrue($answered);
        $this->assertSame('Nieuw', DB::table('quotes')->where('id', $quote)->value('title'));
    }

    public function test_an_article_that_became_composed_gets_the_cost_price_of_the_backup(): void
    {
        [$article, $part] = $this->articles(['BUIS' => 5000, 'KLEM' => 700]);
        DB::table('articles')->where('id', $article)->update(['transport_cost_cents' => 120]);
        $this->openSource(['articles', 'article_components']);
        $this->copyToSource(['articles']);
        $this->compose('article_components', $article, $part);
        $this->assertSame(700, DB::table('articles')->where('id', $article)->value('cost_price_cents'));

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/backups/records/artikelen/'.$article, ['password' => 'password'])->assertOk();
        $this->assertSame([5000, 120], array_values((array) DB::table('articles')->where('id', $article)->first(['cost_price_cents', 'transport_cost_cents'])));
        $this->assertSame(0, DB::table('article_components')->count());
    }

    /** A backup from before composed products has no table with parts: the article had none then. */
    public function test_an_older_backup_brings_a_composed_article_back_without_parts(): void
    {
        [$article, $part] = $this->articles(['BUIS' => 5000, 'KLEM' => 700]);
        DB::table('articles')->where('id', $article)->update(['transport_cost_cents' => 120]);
        $this->openSource(['articles']);
        $this->copyToSource(['articles']);
        $this->compose('article_components', $article, $part);

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups/records/artikelen/'.$article)->assertOk()
            ->assertJsonFragment(['label' => 'onderdelen', 'backup' => 0, 'current' => 1]);
        $this->postJson('/api/admin/backups/records/artikelen/'.$article, ['password' => 'password'])->assertOk();
        $this->assertSame([5000, 120], array_values((array) DB::table('articles')->where('id', $article)->first(['cost_price_cents', 'transport_cost_cents'])));
        $this->assertSame(0, DB::table('article_components')->count());
    }

    public function test_a_restore_never_makes_a_nested_or_circular_composition(): void
    {
        [$article, $part, $other] = $this->articles(['SET' => 100, 'DEEL' => 200, 'LOS' => 300]);
        $this->openSource(['articles', 'article_components']);
        $this->copyToSource(['articles']);
        $this->compose('hub_herstelbron.article_components', $article, $part);
        $this->actingAs(User::factory()->admin()->create());

        // By now the part of the backup is composed itself: of another article, or of this one.
        foreach ([$other, $article] as $inner) {
            DB::table('article_components')->delete();
            $this->compose('article_components', $part, $inner);
            $answer = $this->postJson('/api/admin/backups/records/artikelen/'.$article, ['password' => 'password'])->assertStatus(409)->assertJsonPath('code', 'conflict');
            $this->assertStringStartsWith('Terugzetten lukte niet: ', $this->stringOf($answer->json('message')));
            $this->assertSame([$part], DB::table('article_components')->pluck('article_id')->all());
        }

        // Without the conflict it comes back composed, at the cost price its part has now.
        DB::table('article_components')->delete();
        DB::table('articles')->where('id', $part)->update(['cost_price_cents' => 250]);
        $this->postJson('/api/admin/backups/records/artikelen/'.$article, ['password' => 'password'])->assertOk();
        $this->assertSame(250, DB::table('articles')->where('id', $article)->value('cost_price_cents'));
    }

    public function test_a_restore_never_leaves_an_active_composed_article_with_an_archived_part(): void
    {
        [$article, $part] = $this->articles(['SET' => 100, 'DEEL' => 200]);
        $this->openSource(['articles', 'article_components']);
        $this->copyToSource(['articles']);
        $this->compose('hub_herstelbron.article_components', $article, $part);
        $this->actingAs(User::factory()->admin()->create());

        // The backup has the composition, by now the part is in the archive.
        DB::table('articles')->where('id', $part)->update(['archived_at' => now()]);
        $answer = $this->postJson('/api/admin/backups/records/artikelen/'.$article, ['password' => 'password'])->assertStatus(409)->assertJsonPath('code', 'conflict');
        $this->assertStringContainsString('DEEL', $this->stringOf($answer->json('message')));
        $this->assertSame(0, DB::table('article_components')->count());
        $this->assertSame(100, DB::table('articles')->where('id', $article)->value('cost_price_cents'));

        // An article that was archived itself comes back into the archive, whatever its part is now.
        DB::table('hub_herstelbron.articles')->where('id', $article)->update(['archived_at' => now()]);
        $this->postJson('/api/admin/backups/records/artikelen/'.$article, ['password' => 'password'])->assertOk();
        $this->assertSame(1, DB::table('article_components')->count());
        $this->assertNotNull(DB::table('articles')->where('id', $article)->value('archived_at'));
    }

    public function test_a_restore_never_archives_a_part_of_an_active_composed_article(): void
    {
        [$article, $part] = $this->articles(['SET' => 100, 'DEEL' => 200]);
        $this->openSource(['articles', 'article_components']);
        $this->copyToSource(['articles']);
        DB::table('hub_herstelbron.articles')->where('id', $part)->update(['archived_at' => now(), 'name' => 'Oud']);
        $this->compose('article_components', $article, $part);
        $this->actingAs(User::factory()->admin()->create());

        $answer = $this->postJson('/api/admin/backups/records/artikelen/'.$part, ['password' => 'password'])->assertStatus(409)->assertJsonPath('code', 'conflict');
        $this->assertStringContainsString('SET', $this->stringOf($answer->json('message')));
        $this->assertNull(DB::table('articles')->where('id', $part)->value('archived_at'));
        $this->assertNotSame('Oud', DB::table('articles')->where('id', $part)->value('name'));

        // Once the composed article is in the archive itself, the part may go there too.
        DB::table('articles')->where('id', $article)->update(['archived_at' => now()]);
        $this->postJson('/api/admin/backups/records/artikelen/'.$part, ['password' => 'password'])->assertOk();
        $this->assertNotNull(DB::table('articles')->where('id', $part)->value('archived_at'));
    }

    public function test_a_removed_quote_comes_back_with_its_payment_moments(): void
    {
        $base = ['tenant_id' => app(Tenancy::class)->id(), 'created_at' => now(), 'updated_at' => now()];
        $quote = (string) Str::uuid();
        DB::table('quotes')->insert([...$base, 'id' => $quote, 'number' => 'OF-1', 'title' => 'Tuin', 'customer' => '{}', 'customer_name' => 'X', 'vat_breakdown' => '[]', 'quote_date' => '2026-12-01', 'valid_until' => '2026-12-31', 'payment_schedule' => '30-70']);
        $this->openSource(['quotes', 'quote_lines', 'quote_instalments']);
        $this->copyToSource(['quotes']);
        foreach ([3000, 7000] as $index => $share) {
            // The invoice of the first one no longer exists.
            DB::table('hub_herstelbron.quote_instalments')->insert([...$base, 'id' => (string) Str::uuid(), 'quote_id' => $quote, 'position' => $index + 1, 'pct_bp' => $share, 'moment' => 'akkoord', 'moment_name' => 'Bij akkoord', 'events' => '[]', 'invoice_id' => $index === 0 ? (string) Str::uuid() : null]);
        }
        DB::table('quotes')->where('id', $quote)->delete();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups/records/offertes/'.$quote)->assertOk()->assertJsonPath('record.children.1', ['label' => 'betaalmomenten', 'backup' => 2, 'current' => 0]);
        $this->postJson('/api/admin/backups/records/offertes/'.$quote, ['password' => 'password'])->assertOk()->assertJsonPath('created', true);
        $this->assertSame([3000, 7000], DB::table('quote_instalments')->where('quote_id', $quote)->whereNull('invoice_id')->orderBy('position')->pluck('pct_bp')->all());
    }

    public function test_an_answered_quote_in_the_bin_comes_back_as_it_was(): void
    {
        $quote = $this->acceptedQuote();
        $this->openSource(['quotes', 'quote_lines', 'quote_instalments']);
        $this->copyToSource(['quotes', 'quote_lines']);
        DB::table('hub_herstelbron.quotes')->update(['title' => 'Oud', 'acceptance' => null]);
        $this->actingAs(User::factory()->admin()->create());
        $path = '/api/admin/backups/records/offertes/'.$quote;
        // In the app: locked, as before.
        $this->postJson($path, ['password' => 'password'])->assertStatus(409);

        DB::table('quotes')->where('id', $quote)->update(['deleted_at' => now()]);
        $this->getJson('/api/admin/backups/records/offertes?q=OF-1')->assertOk()->assertJsonPath('records.0.live', false);
        $this->getJson($path)->assertOk()->assertJsonPath('record.live', false)->assertJsonPath('record.locked', '')
            ->assertJsonPath('record.children', [])->assertJsonCount(1, 'record.fields')->assertJsonPath('record.fields.0.field', 'deleted_at');
        $this->postJson($path, ['password' => 'password'])->assertOk()->assertJsonPath('created', false);

        $row = DB::table('quotes')->where('id', $quote)->first();
        $this->assertNotNull($row);
        $this->assertNull($row->deleted_at);
        $this->assertSame('Tuin', $row->title);
        $this->assertStringContainsString('Jansen', (string) json_encode($row->acceptance));
        $this->assertSame(1, DB::table('quote_lines')->where('quote_id', $quote)->count());
    }

    public function test_an_accepted_quote_removed_for_good_comes_back_with_the_acceptance_but_without_its_link(): void
    {
        $quote = $this->acceptedQuote();
        $this->openSource(['quotes', 'quote_lines', 'quote_instalments']);
        $this->copyToSource(['quotes', 'quote_lines']);
        DB::table('quote_lines')->where('quote_id', $quote)->delete();
        DB::table('quotes')->where('id', $quote)->delete();

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/backups/records/offertes/'.$quote, ['password' => 'password'])->assertOk()->assertJsonPath('created', true);
        $restored = Quote::query()->findOrFail($quote);
        $this->assertSame('Jansen', $restored->acceptance['name'] ?? null);
        $this->assertNotNull($restored->responded_at);
        $this->assertTrue($restored->isLocked());
        $this->assertNull($restored->share_hash);
    }

    public function test_an_erased_customer_never_comes_back(): void
    {
        $base = ['tenant_id' => app(Tenancy::class)->id(), 'created_at' => now(), 'updated_at' => now()];
        $customer = (string) Str::uuid();
        DB::table('customers')->insert([...$base, 'id' => $customer, 'name' => 'Jansen', 'email' => 'jansen@example.test']);
        $quote = $this->acceptedQuote($customer);
        DB::table('quotes')->update(['acceptance' => null, 'responded_at' => null]);
        $workOrder = (string) Str::uuid();
        DB::table('work_orders')->insert([...$base, 'id' => $workOrder, 'number' => 'WO-1', 'title' => 'Aanleg Jansen', 'customer_id' => $customer, 'customer' => '{}', 'customer_name' => 'Jansen', 'data' => '{}']);
        $this->openSource(['customers', 'quotes', 'quote_lines', 'quote_instalments', 'work_orders']);
        $this->copyToSource(['customers', 'quotes', 'quote_lines', 'work_orders']);
        DB::table('customers')->update(['name' => 'Verwijderde persoon', 'email' => null, 'anonymized_at' => now()]);
        DB::table('quotes')->update(['customer_name' => 'Verwijderde persoon']);
        // Removed for good since: the customer is then only known from the backup.
        DB::table('work_orders')->delete();

        $this->actingAs(User::factory()->admin()->create());
        foreach (['klanten' => $customer, 'offertes' => $quote, 'werkorders' => $workOrder] as $kind => $id) {
            $this->getJson("/api/admin/backups/records/{$kind}?q=jansen")->assertOk()->assertJsonCount(0, 'records');
            $this->getJson("/api/admin/backups/records/{$kind}/{$id}")->assertOk()->assertJsonPath('record.locked', fn (string $reason): bool => str_contains($reason, 'gewist'));
            $this->postJson("/api/admin/backups/records/{$kind}/{$id}", ['password' => 'password'])->assertStatus(409)->assertJsonPath('code', 'locked');
        }
        $this->assertSame('Verwijderde persoon', DB::table('customers')->where('id', $customer)->value('name'));
        $this->assertSame('Verwijderde persoon', DB::table('quotes')->where('id', $quote)->value('customer_name'));
        $this->assertSame(0, DB::table('work_orders')->count());
    }

    /** An accepted quote with one line and a link; returns its id. */
    private function acceptedQuote(?string $customer = null): string
    {
        $base = ['tenant_id' => app(Tenancy::class)->id(), 'created_at' => now(), 'updated_at' => now()];
        $quote = (string) Str::uuid();
        DB::table('quotes')->insert([...$base, 'id' => $quote, 'customer_id' => $customer, 'number' => 'OF-1', 'status' => 'akkoord', 'title' => 'Tuin', 'customer' => '{}', 'customer_name' => 'Jansen', 'vat_breakdown' => '[]',
            'quote_date' => '2026-12-01', 'valid_until' => '2026-12-31', 'acceptance' => '{"answer":"akkoord","name":"Jansen"}', 'responded_at' => now(), 'share_hash' => str_repeat('a', 64)]);
        DB::table('quote_lines')->insert(['tenant_id' => $base['tenant_id'], 'id' => (string) Str::uuid(), 'quote_id' => $quote, 'line_key' => 'r1', 'position' => 1, 'quantity_hundredths' => 100, 'unit_price_cents' => 100, 'amount_cents' => 100, 'vat_rate' => 21, 'description' => 'Sproeier']);

        return $quote;
    }

    public function test_what_the_archive_removes_comes_back_or_is_a_known_exception(): void
    {
        // Known gap: the registration of a work order (hours, material, photos) is tied to stock bookings and files.
        $exceptions = ['work_order_hours', 'work_order_materials', 'work_order_photos', 'work_order_extras', 'work_order_costings', 'season_reminders_sent'];
        foreach (array_intersect_key(ArchiveKind::OWNED, RecordRestore::ENTITIES) as $kind => $tables) {
            $this->assertSame([], array_values(array_diff($tables, array_column(RecordRestore::ENTITIES[$kind]['children'], 'table'), $exceptions)), "{$kind}: removed for good, but not restored");
        }
    }

    /**
     * @param  non-empty-array<string, int>  $costs  cost price per code
     * @return list<string>
     */
    private function articles(array $costs): array
    {
        $ids = [];
        foreach ($costs as $code => $cents) {
            $ids[] = $id = (string) Str::uuid();
            DB::table('articles')->insert(['id' => $id, 'tenant_id' => app(Tenancy::class)->id(), 'code' => $code, 'name' => $code, 'unit' => 'st', 'cost_price_cents' => $cents, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $ids;
    }

    private function compose(string $table, string $article, string $part): void
    {
        DB::table($table)->insert(['id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'article_id' => $article, 'component_id' => $part, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * @return array{string, string, string} ids of the article, the supplier and their link
     */
    private function articleWithPack(string $tenant, string $pack): array
    {
        [$article, $supplier, $link] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];
        $base = ['tenant_id' => $tenant, 'created_at' => now(), 'updated_at' => now()];
        DB::table('articles')->insert([...$base, 'id' => $article, 'code' => 'KBI.20.12', 'name' => 'Knie', 'unit' => 'st']);
        DB::table('suppliers')->insert([...$base, 'id' => $supplier, 'name' => 'Leverancier BV']);
        DB::table('article_suppliers')->insert([...$base, 'id' => $link, 'article_id' => $article, 'supplier_id' => $supplier, 'preferred' => true]);
        DB::table('article_supplier_packs')->insert([...$base, 'id' => (string) Str::uuid(), 'article_supplier_id' => $link, 'name' => $pack, 'qty' => 12]);

        return [$article, $supplier, $link];
    }

    /** @param  list<string>  $tables */
    private function copyToSource(array $tables): void
    {
        foreach ($tables as $table) {
            $names = DB::table('information_schema.columns')->where('table_schema', 'hub_herstelbron')->where('table_name', $table)->where('is_generated', 'NEVER')->pluck('column_name');
            $columns = '"'.$names->implode('", "').'"';
            DB::statement("INSERT INTO hub_herstelbron.{$table} ({$columns}) SELECT {$columns} FROM {$table}");
        }
    }
}
