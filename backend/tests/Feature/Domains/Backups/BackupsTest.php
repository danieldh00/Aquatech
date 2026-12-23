<?php

namespace Tests\Feature\Domains\Backups;

use App\Domains\Backups\DriveBackup;
use App\Domains\Backups\DriveCheck;
use App\Domains\Backups\DriveClient;
use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\Jobs\CheckDriveJob;
use App\Domains\Backups\Jobs\SyncDriveJob;
use App\Domains\Monitoring\MonitoringChecks;
use App\Domains\Monitoring\MonitoringSettings;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Back-ups (ADR 0114, 0115): the server dumps read-only in Beheer > Systeem > Back-ups, the copy to Google Drive in
 * Beheer > Koppelingen (never a secret or token back) and the check of that copy. Google is faked; nothing leaves
 * the test.
 */
final class BackupsTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'GOCSPX-geheim-van-de-app';

    private const string REFRESH = 'refresh-token-van-google';

    private string $directory;

    /** @var array<string, array{id: string, name: string, size: int, sha256: string, body: string}> files "on Drive" by name */
    private array $drive = [];

    /** @var list<string> names uploaded during the test */
    private array $uploads = [];

    /** @var list<string> ids deleted during the test */
    private array $deleted = [];

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-12 10:00:00');
        $this->directory = sys_get_temp_dir().'/backups-test-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->directory);
        config(['filesystems.server_backups' => $this->directory]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_everything_needs_beheer(): void
    {
        $this->getJson('/api/admin/backups')->assertUnauthorized();
        $this->getJson('/api/admin/backups/restore-test/export')->assertUnauthorized();
        $this->postJson('/api/admin/backups/drive/sync')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/admin/backups')->assertForbidden();
        $this->getJson('/api/admin/backups/drive')->assertForbidden();
        $this->putJson('/api/admin/backups/drive', ['enabled' => true])->assertForbidden();
        $this->postJson('/api/admin/backups/drive/connect')->assertForbidden();
        $this->postJson('/api/admin/backups/drive/sync')->assertForbidden();
        $this->postJson('/api/admin/backups/check/run')->assertForbidden();
        $this->getJson('/api/admin/backups/restore-test/export')->assertForbidden();
    }

    public function test_overview_lists_the_server_dumps_newest_first(): void
    {
        $this->dump('aquatech-20261212-031500.dump.enc', 'inhoud-1');
        $this->dump('hub-20261212-031600.dump.enc', 'inhoud-2');
        $this->dump('aquatech-20261211-031500.dump.enc', 'inhoud-0');
        file_put_contents($this->directory.'/iets-anders.txt', 'x');
        symlink('/etc/passwd', $this->directory.'/aquatech-20261212-040000.dump.enc');
        file_put_contents($this->directory.'/laatste-geslaagd', "2026-12-12T02:16:00Z\n");
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/backups')->assertOk()
            ->assertJsonPath('server.configured', true)
            ->assertJsonPath('server.readable', true)
            ->assertJsonPath('server.stale', false)
            ->assertJsonPath('server.latest_name', 'hub-20261212-031600.dump.enc')
            ->assertJsonPath('server.last_success_at', '2026-12-12T02:16:00+00:00')
            ->assertJsonCount(3, 'server.items')
            ->assertJsonPath('server.items.0.name', 'hub-20261212-031600.dump.enc')
            ->assertJsonPath('server.items.0.made_at', '2026-12-12T02:16:00+00:00')
            ->assertJsonPath('server.items.0.size', 8)
            ->assertJsonPath('server.items.0.hmac', true)
            ->assertJsonPath('drive.connected', false)
            ->assertJsonPath('check.enabled', true);
    }

    public function test_overview_warns_when_the_newest_dump_is_old_or_the_folder_is_missing(): void
    {
        $this->dump('aquatech-20261209-031500.dump.enc', 'oud');
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('server.stale', true);

        config(['filesystems.server_backups' => '']);
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('server.configured', false)->assertJsonCount(0, 'server.items');
    }

    public function test_overview_shows_the_disk_usage_written_by_the_server_task(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('disk', null);

        file_put_contents($this->directory.'/schijf.json', json_encode([
            'checked_at' => '2026-12-16T05:15:00Z',
            'free_pct' => 21,
            'total_mb' => 40000,
            'used_mb' => 31600,
            'images' => 14,
            'parts' => [['name' => "Docker\n(images)", 'mb' => 12000], ['name' => 'Logs', 'mb' => -5], 'rommel'],
        ], JSON_THROW_ON_ERROR));
        $this->getJson('/api/admin/backups')->assertOk()
            ->assertJsonPath('disk.free_pct', 21)
            ->assertJsonPath('disk.images', 14)
            ->assertJsonCount(2, 'disk.parts')
            ->assertJsonPath('disk.parts.0.name', 'Docker (images)')
            ->assertJsonPath('disk.parts.1.mb', 0);

        file_put_contents($this->directory.'/schijf.json', json_encode(['free_pct' => 500, 'checked_at' => 'gisteren'], JSON_THROW_ON_ERROR));
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('disk.free_pct', null)->assertJsonPath('disk.checked_at', '');
    }

    public function test_overview_shows_the_restore_test_written_by_the_server_task(): void
    {
        $this->dump('hub-20261212-031600.dump.enc', 'inhoud');
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('restore_test', null);

        file_put_contents($this->directory.'/hersteltest.json', json_encode([
            'state' => 'waarschuwing',
            'started_at' => '2026-12-12T03:30:00Z',
            'finished_at' => '2026-12-12T03:41:00Z',
            'backup_name' => 'hub-20261212-031600.dump.enc',
            'backup_at' => '2026-12-12T02:16:00Z',
            'message' => "Teruggezet, maar\n1 tabel afwijkend.",
            'checks' => [['name' => 'Gebruikers aanwezig', 'ok' => true], ['name' => 'App start', 'ok' => false], 'rommel'],
            'tables' => ['backup' => 80, 'production' => 81],
            'migrations' => ['backup' => 290, 'production' => 291],
        ], JSON_THROW_ON_ERROR));

        $this->getJson('/api/admin/backups')->assertOk()
            ->assertJsonPath('restore_test.state', 'waarschuwing')
            ->assertJsonPath('restore_test.finished_at', '2026-12-12T03:41:00Z')
            ->assertJsonPath('restore_test.message', 'Teruggezet, maar 1 tabel afwijkend.')
            ->assertJsonCount(2, 'restore_test.checks')
            ->assertJsonPath('restore_test.checks.1.ok', false)
            ->assertJsonPath('restore_test.tables.production', 81)
            ->assertJsonPath('restore_test.migrations.backup', 290);
    }

    public function test_the_restore_test_exports_to_excel_and_is_404_while_it_never_ran(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups/restore-test/export')->assertNotFound();

        file_put_contents($this->directory.'/hersteltest.json', json_encode([
            'state' => 'geslaagd', 'started_at' => '2026-12-12T03:30:00Z', 'finished_at' => '2026-12-12T03:41:00Z',
            'backup_name' => 'hub-20261212-031600.dump.enc', 'backup_at' => '2026-12-12T02:16:00Z', 'message' => 'Alles teruggezet.',
            'checks' => [['name' => 'Gebruikers aanwezig', 'ok' => true], ['name' => 'App start', 'ok' => false]],
            'tables' => ['backup' => 80, 'production' => 80], 'migrations' => ['backup' => 290, 'production' => 290],
        ], JSON_THROW_ON_ERROR));
        $response = $this->get('/api/admin/backups/restore-test/export')->assertOk();
        $this->assertStringContainsString('attachment; filename="hersteltest-', (string) $response->headers->get('Content-Disposition'));
        $table = (new XlsxReader)->read((string) $response->getContent());
        $this->assertSame('Onderdeel', $table['headers'][0]);
        $this->assertSame('Uitslag', $table['rows'][0]['cells'][0]);
        $this->assertSame('Geslaagd', $table['rows'][0]['cells'][1]);
    }

    public function test_an_unreadable_or_odd_restore_test_file_is_never_trusted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        file_put_contents($this->directory.'/hersteltest.json', 'geen json');
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('restore_test', null);

        file_put_contents($this->directory.'/hersteltest.json', json_encode(['state' => 'geslaagd!', 'finished_at' => 'gisteren', 'tables' => ['backup' => -3]], JSON_THROW_ON_ERROR));
        $this->getJson('/api/admin/backups')->assertOk()
            ->assertJsonPath('restore_test.state', 'mislukt')
            ->assertJsonPath('restore_test.finished_at', '')
            ->assertJsonPath('restore_test.tables.backup', 0);

        unlink($this->directory.'/hersteltest.json');
        symlink('/etc/passwd', $this->directory.'/hersteltest.json');
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('restore_test', null);
    }

    public function test_the_monitoring_check_reports_a_failed_or_overdue_restore_test(): void
    {
        $check = collect(app(MonitoringChecks::class)->all())->firstWhere('key', 'hersteltest');
        $this->assertIsArray($check);
        $run = fn (): array => $check['run'](app(MonitoringSettings::class)->config());
        $write = fn (string $state, string $finished) => file_put_contents($this->directory.'/hersteltest.json', json_encode(['state' => $state, 'finished_at' => $finished, 'message' => 'x'], JSON_THROW_ON_ERROR));

        $this->assertTrue(data_get($run(), 'skip'), 'never ran: nothing to check');
        $write('geslaagd', '2026-12-10T03:41:00Z');
        $this->assertTrue(data_get($run(), 'ok'));
        $write('mislukt', '2026-12-10T03:41:00Z');
        $this->assertSame('fout', data_get($run(), 'severity'));
        $write('waarschuwing', '2026-12-10T03:41:00Z');
        $this->assertSame('waarschuwing', data_get($run(), 'severity'));
        $write('geslaagd', '2026-11-30T03:41:00Z');
        $this->assertSame('waarschuwing', data_get($run(), 'severity'));

        file_put_contents($this->directory.'/hersteltest.json', json_encode(['state' => 'bezig', 'started_at' => '2026-12-12T09:30:00Z', 'finished_at' => ''], JSON_THROW_ON_ERROR));
        $this->assertTrue(data_get($run(), 'ok'), 'a run that just started is fine');
        file_put_contents($this->directory.'/hersteltest.json', json_encode(['state' => 'bezig', 'started_at' => '2026-12-12T05:00:00Z', 'finished_at' => ''], JSON_THROW_ON_ERROR));
        $this->assertSame('waarschuwing', data_get($run(), 'severity'), 'killed mid-run');
        file_put_contents($this->directory.'/hersteltest.json', json_encode(['state' => 'bezig', 'started_at' => '2026-11-20T05:00:00Z', 'finished_at' => ''], JSON_THROW_ON_ERROR));
        $this->assertSame('waarschuwing', data_get($run(), 'severity'), 'stuck for weeks');
    }

    public function test_drive_settings_are_stored_without_giving_the_secret_back(): void
    {
        (new Settings)->set('appPublicUrl', 'https://hub.example.nl/');
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['keep_days' => 0, 'client_id' => 'x y']))
            ->assertUnprocessable()->assertJsonValidationErrors(['keep_days', 'client_id']);
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['redirect_uri' => 'http://hub.example.nl/elders']))
            ->assertUnprocessable()->assertJsonValidationErrors(['redirect_uri']);

        $response = $this->putJson('/api/admin/backups/drive', $this->driveForm())->assertOk()
            ->assertJsonPath('drive.configured', true)->assertJsonPath('drive.secret_set', true)->assertJsonPath('drive.keep_days', 10)
            ->assertJsonPath('drive.effective_redirect', 'https://hub.example.nl/app/beheer/koppelingen/google-drive/terug');
        $this->assertStringNotContainsString(self::SECRET, (string) $response->getContent());
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode(DB::table('settings')->get()->all()));
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode(DB::table('audit_log')->get()->all()));

        // An empty secret keeps the stored one.
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['client_secret' => '']))->assertOk()->assertJsonPath('drive.secret_set', true);
        $this->assertSame(self::SECRET, app(DriveSettings::class)->clientSecret());
    }

    public function test_switching_the_drive_copy_off_or_keeping_fewer_days_needs_the_password(): void
    {
        (new Settings)->set('appPublicUrl', 'https://hub.example.nl/');
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['keep_days' => 30]))->assertOk();

        $this->putJson('/api/admin/backups/drive', $this->driveForm(['keep_days' => 5]))->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['enabled' => false, 'keep_days' => 30]))->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['keep_days' => 5, 'password' => 'fout']))->assertUnprocessable();
        $this->assertSame(30, app(DriveSettings::class)->config()['keep_days']);

        // Keeping longer needs no password; keeping fewer days does, and with it the change goes through.
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['keep_days' => 60]))->assertOk();
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['keep_days' => 5, 'password' => 'password']))->assertOk()->assertJsonPath('drive.keep_days', 5);
    }

    public function test_changing_the_google_app_or_folder_while_the_copy_is_on_needs_the_password(): void
    {
        (new Settings)->set('appPublicUrl', 'https://hub.example.nl/');
        $this->actingAs(User::factory()->admin()->create());
        // First-time setup while the copy is off needs no password, whatever is filled in.
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['enabled' => false]))->assertOk();
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['enabled' => false, 'folder_name' => 'Elders']))->assertOk();
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['folder_name' => 'Elders']))->assertOk();

        // Melding: TAK-0309. Each credential or the folder, changed while on, is refused without the own password.
        $changes = [
            ['client_id' => '999-xyz.apps.googleusercontent.com'],
            ['client_secret' => 'een-ander-geheim-1234'],
            ['redirect_uri' => 'https://elders.example.nl/app/beheer/koppelingen/google-drive/terug'],
            ['folder_name' => 'Andere map'],
        ];
        foreach ($changes as $change) {
            $this->putJson('/api/admin/backups/drive', $this->driveForm(['folder_name' => 'Elders', ...$change]))
                ->assertUnprocessable()->assertJsonValidationErrors(['password']);
            $this->putJson('/api/admin/backups/drive', $this->driveForm(['folder_name' => 'Elders', ...$change, 'password' => 'fout']))
                ->assertUnprocessable()->assertJsonValidationErrors(['password']);
        }
        $stored = app(DriveSettings::class);
        $this->assertSame(['123-abc.apps.googleusercontent.com', '', 'Elders'], [$stored->config()['client_id'], $stored->config()['redirect_uri'], $stored->config()['folder_name']]);
        $this->assertSame(self::SECRET, $stored->clientSecret());

        // The same values again, or an empty secret, need no password.
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['folder_name' => 'Elders']))->assertOk();
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['folder_name' => 'Elders', 'client_secret' => '']))->assertOk();

        // With the own password each change goes through.
        $this->putJson('/api/admin/backups/drive', $this->driveForm(['folder_name' => 'Andere map', 'client_secret' => 'een-ander-geheim-1234', 'password' => 'password']))
            ->assertOk()->assertJsonPath('drive.folder_name', 'Andere map');
        $this->assertSame('een-ander-geheim-1234', app(DriveSettings::class)->clientSecret());
    }

    public function test_connecting_stores_the_refresh_token_and_finds_the_folder(): void
    {
        (new Settings)->set('appPublicUrl', 'https://hub.example.nl/');
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->putJson('/api/admin/backups/drive', $this->driveForm())->assertOk();
        $this->fakeGoogle();

        $url = $this->postJson('/api/admin/backups/drive/connect')->assertOk()->json('url');
        $this->assertIsString($url);
        $this->assertStringStartsWith(DriveClient::AUTHORIZE.'?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame(['123-abc.apps.googleusercontent.com', 'offline', 'consent', DriveClient::SCOPE], [$query['client_id'], $query['access_type'], $query['prompt'], $query['scope']]);
        $this->assertSame('https://hub.example.nl/app/beheer/koppelingen/google-drive/terug', $query['redirect_uri']);

        $this->postJson('/api/admin/backups/drive/callback', ['state' => str_repeat('a', 48), 'code' => 'code-1'])->assertStatus(400);
        $response = $this->postJson('/api/admin/backups/drive/callback', ['state' => $query['state'], 'code' => 'code-1'])->assertOk()
            ->assertJsonPath('drive.connected', true)->assertJsonPath('drive.state.account', 'kantoor@example.nl')
            ->assertJsonPath('drive.state.folder_name', 'AquaTech back-ups');
        $this->assertStringNotContainsString(self::REFRESH, (string) $response->getContent());
        $this->assertStringNotContainsString(self::REFRESH, (string) json_encode(DB::table('settings')->get()->all()));
        $this->assertSame(self::REFRESH, app(DriveSettings::class)->refreshToken());
        // The same state cannot be used twice.
        $this->postJson('/api/admin/backups/drive/callback', ['state' => $query['state'], 'code' => 'code-1'])->assertStatus(400);

        $this->postJson('/api/admin/backups/drive/disconnect')->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->postJson('/api/admin/backups/drive/disconnect', ['password' => 'fout'])->assertUnprocessable();
        $this->assertSame(self::REFRESH, app(DriveSettings::class)->refreshToken());
        $this->postJson('/api/admin/backups/drive/disconnect', ['password' => 'password'])->assertOk()->assertJsonPath('drive.connected', false);
        $this->assertSame('', app(DriveSettings::class)->refreshToken());
        Http::assertSent(fn (Request $request): bool => $request->url() === DriveClient::REVOKE);
    }

    public function test_upload_round_copies_new_dumps_and_prunes_old_ones_on_drive(): void
    {
        $this->connect();
        $this->dump('aquatech-20261212-031500.dump.enc', 'nieuw');
        $this->dump('aquatech-20261101-031500.dump.enc', 'te oud voor de bewaartermijn');
        foreach (['20261120', '20261121', '20261122', '20261123'] as $day) {
            $this->onDrive("aquatech-{$day}-031500.dump.enc", "oud {$day}");
            $this->onDrive("aquatech-{$day}-031500.dump.enc.hmac", 'hmac');
        }
        $this->fakeGoogle();

        $result = app(DriveBackup::class)->sync('handmatig');

        $this->assertSame(['aquatech-20261212-031500.dump.enc'], $result['uploaded']);
        $this->assertSame(['aquatech-20261212-031500.dump.enc', 'aquatech-20261212-031500.dump.enc.hmac'], $this->uploads);
        // The new upload counts: the newest three stay whatever their age, older ones beyond the retention go.
        $this->assertSame(['aquatech-20261121-031500.dump.enc', 'aquatech-20261120-031500.dump.enc'], $result['removed']);
        $this->assertSame([
            'id-aquatech-20261121-031500.dump.enc', 'id-aquatech-20261121-031500.dump.enc.hmac',
            'id-aquatech-20261120-031500.dump.enc', 'id-aquatech-20261120-031500.dump.enc.hmac',
        ], $this->deleted);
        $state = app(DriveSettings::class)->state();
        $this->assertSame('aquatech-20261212-031500.dump.enc', $state['uploaded'][0]['name']);
        $this->assertNotSame('', $state['last_ok_at']);

        // A second round has nothing to do.
        $this->uploads = [];
        app(DriveBackup::class)->sync('handmatig');
        $this->assertSame([], $this->uploads);
    }

    public function test_automatic_round_waits_when_switched_off_or_after_a_failure(): void
    {
        $this->connect(['enabled' => false]);
        $first = app(DriveBackup::class)->sync();
        $this->assertSame('disabled', $first['skipped'] ?? null);

        app(DriveSettings::class)->saveConfig(['enabled' => true]);
        app(DriveSettings::class)->record(false, 'upload', 'Mislukt');
        $second = app(DriveBackup::class)->sync();
        $this->assertSame('backoff', $second['skipped'] ?? null);
    }

    public function test_a_revoked_token_asks_to_connect_again(): void
    {
        $this->connect();
        $this->dump('aquatech-20261212-031500.dump.enc', 'nieuw');
        Http::fake([DriveClient::TOKEN => Http::response(['error' => 'invalid_grant'], 400)]);

        $result = app(DriveBackup::class)->sync('handmatig');

        $this->assertSame('reconnect', $result['code'] ?? null);
        $this->assertTrue(app(DriveSettings::class)->state()['needs_reconnect']);
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('drive.needs_reconnect', true)->assertJsonPath('drive.failing', true);
    }

    public function test_sync_and_check_buttons_start_a_job(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/backups/drive/sync')->assertStatus(409)->assertJsonPath('code', 'not_connected');
        $this->postJson('/api/admin/backups/check/run')->assertStatus(409);

        $this->connect();
        $this->postJson('/api/admin/backups/drive/sync')->assertStatus(202);
        $this->postJson('/api/admin/backups/check/run')->assertStatus(202);
        Queue::assertPushed(SyncDriveJob::class);
        Queue::assertPushed(CheckDriveJob::class);
    }

    public function test_check_compares_the_drive_copy_with_the_server_dump(): void
    {
        $this->connect();
        $this->dump('aquatech-20261212-031500.dump.enc', 'zelfde inhoud');
        $this->onDrive('aquatech-20261212-031500.dump.enc', 'zelfde inhoud');
        $this->onDrive('aquatech-20261212-031500.dump.enc.hmac', 'hmac van aquatech-20261212-031500.dump.enc');
        $this->onDrive('aquatech-20261211-031500.dump.enc', 'ouder');
        $this->fakeGoogle();

        $run = app(DriveCheck::class)->run('handmatig');

        $this->assertSame('geslaagd', $run['state'] ?? null, (string) json_encode($run));
        $this->assertSame([true], array_column($run['files'], 'match'));
        $this->assertSame([], glob(storage_path('app/private/backup-check-*')) ?: [], 'the downloaded copy is always removed');
        $this->assertCount(1, app(DriveSettings::class)->check()['runs'], 'the finished run replaces the running one');
    }

    public function test_check_fails_when_the_copy_differs_or_drive_is_empty(): void
    {
        $this->connect();
        $this->dump('aquatech-20261212-031500.dump.enc', 'op de server');
        $this->fakeGoogle();
        $empty = app(DriveCheck::class)->run('handmatig');
        $this->assertSame('mislukt', $empty['state'] ?? null);

        $this->onDrive('aquatech-20261212-031500.dump.enc', 'iets anders!');
        $this->onDrive('aquatech-20261212-031500.dump.enc.hmac', 'hmac van aquatech-20261212-031500.dump.enc');
        $run = app(DriveCheck::class)->run('handmatig');
        $this->assertSame('mislukt', $run['state'] ?? null);
        $this->assertSame('Wijkt af van de back-up op de server.', $run['files'][0]['message'] ?? null);
        $this->assertCount(2, app(DriveSettings::class)->check()['runs']);
    }

    public function test_check_without_the_local_dump_or_hmac_is_a_warning(): void
    {
        $this->connect();
        $this->onDrive('hub-20261212-031600.dump.enc', 'alleen op drive');
        $this->fakeGoogle();

        $run = app(DriveCheck::class)->run('handmatig');

        $this->assertSame('waarschuwing', $run['state'] ?? null);
        $this->assertNull($run['files'][0]['match']);
    }

    public function test_check_schedule_is_saved_and_runs_once_per_week(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/backups/check', ['enabled' => true, 'day' => 9, 'time' => '25:00'])->assertUnprocessable()->assertJsonValidationErrors(['day', 'time']);
        $this->putJson('/api/admin/backups/check', ['enabled' => true, 'day' => 6, 'time' => '04:30'])->assertOk()->assertJsonPath('check.day', 6);

        $check = app(DriveCheck::class);
        $this->assertFalse($check->due(), 'not connected: nothing to check');
        $this->connect();
        // Saturday 12 December 10:00: the moment of today 04:30 has passed and there was no run yet.
        $this->assertTrue($check->due());
        app(DriveSettings::class)->saveCheck(['runs' => [['state' => 'geslaagd', 'trigger' => 'schema', 'started_at' => '2026-12-12T04:31:00+00:00', 'finished_at' => '2026-12-12T04:32:00+00:00', 'files' => [], 'message' => '']]]);
        $this->assertFalse($check->due());
        $this->assertTrue($check->due(CarbonImmutable::parse('2026-12-19 04:00:00')));
        $this->assertSame('2026-12-12T03:30:00+00:00', DriveCheck::lastDueAt(6, '04:30', CarbonImmutable::now())->toIso8601String());
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function driveForm(array $extra = []): array
    {
        return ['enabled' => true, 'client_id' => '123-abc.apps.googleusercontent.com', 'client_secret' => self::SECRET, 'redirect_uri' => '', 'folder_name' => '', 'keep_days' => 10, ...$extra];
    }

    /**
     * A connected Drive copy, as after the OAuth round.
     *
     * @param  array<string, mixed>  $config
     */
    private function connect(array $config = []): void
    {
        (new Settings)->set('appPublicUrl', 'https://hub.example.nl/');
        $drive = app(DriveSettings::class);
        $drive->saveConfig(['enabled' => true, 'client_id' => '123-abc.apps.googleusercontent.com', 'keep_days' => 14, ...$config]);
        $drive->setClientSecret(self::SECRET);
        $drive->setRefreshToken(self::REFRESH);
        $drive->saveState(['folder_id' => 'map-1', 'folder_name' => 'AquaTech back-ups']);
    }

    /** A server dump with its .hmac file. */
    private function dump(string $name, string $body): void
    {
        file_put_contents($this->directory.'/'.$name, $body);
        file_put_contents($this->directory.'/'.$name.'.hmac', 'hmac van '.$name);
    }

    private function onDrive(string $name, string $body): void
    {
        $this->drive[$name] = ['id' => 'id-'.$name, 'name' => $name, 'size' => strlen($body), 'sha256' => hash('sha256', $body), 'body' => $body];
    }

    /** A small Google: token, account, folder, list, resumable upload, download and delete on the files in $this->drive. */
    private function fakeGoogle(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();
            if ($url === DriveClient::TOKEN) {
                return Http::response(['access_token' => 'access-1', 'expires_in' => 3600, 'refresh_token' => self::REFRESH]);
            }
            if ($url === DriveClient::REVOKE) {
                return Http::response([]);
            }
            if (str_starts_with($url, DriveClient::API.'/about')) {
                return Http::response(['user' => ['emailAddress' => 'kantoor@example.nl']]);
            }
            if (str_starts_with($url, DriveClient::UPLOAD.'/files?uploadType=resumable')) {
                $name = $request->data()['name'] ?? '';
                $this->assertIsString($name);

                return Http::response([], 200, ['Location' => DriveClient::UPLOAD.'/files?upload_id='.rawurlencode($name)]);
            }
            if (str_starts_with($url, DriveClient::UPLOAD.'/files?upload_id=')) {
                $name = rawurldecode(substr($url, strlen(DriveClient::UPLOAD.'/files?upload_id=')));
                $this->uploads[] = $name;
                $this->onDrive($name, $request->body());

                return Http::response(['id' => 'id-'.$name, 'size' => (string) strlen($request->body())]);
            }
            if ($request->method() === 'GET' && str_starts_with($url, DriveClient::API.'/files?')) {
                if (str_contains(urldecode($url), "mimeType='application/vnd.google-apps.folder'")) {
                    return Http::response(['files' => [['id' => 'map-1']]]);
                }

                // Pages of three, in the order the files were put there (oldest first): the client must page and sort itself.
                $files = array_values(array_map(static fn (array $file): array => ['id' => $file['id'], 'name' => $file['name'], 'size' => (string) $file['size'], 'sha256Checksum' => $file['sha256']], $this->drive));
                $token = $request->data()['pageToken'] ?? '0';
                $start = is_string($token) ? (int) $token : 0;
                $page = ['files' => array_slice($files, $start, 3)];
                if ($start + 3 < count($files)) {
                    $page['nextPageToken'] = (string) ($start + 3);
                }

                return Http::response($page);
            }
            if (str_starts_with($url, DriveClient::API.'/files/')) {
                $id = rawurldecode((string) strtok(substr($url, strlen(DriveClient::API.'/files/')), '?'));
                if ($id === 'map-1') {
                    return Http::response(['id' => 'map-1', 'trashed' => false]);
                }
                if ($request->method() === 'DELETE') {
                    $this->deleted[] = $id;

                    return Http::response(null, 204);
                }
                foreach ($this->drive as $file) {
                    if ($file['id'] === $id) {
                        return Http::response($file['body']);
                    }
                }

                return Http::response(['error' => ['message' => 'niet gevonden']], 404);
            }

            return Http::response(['error' => 'onbekend adres in de test: '.$url], 500);
        });
    }

    public function test_a_file_that_is_gone_from_drive_is_uploaded_again(): void
    {
        $this->connect();
        $this->dump('aquatech-20261212-031500.dump.enc', 'nieuw');
        $this->fakeGoogle();
        app(DriveBackup::class)->sync('handmatig');

        // Another folder or account, or removed by hand: Drive no longer has it although this app remembers the upload.
        $this->drive = [];
        $this->uploads = [];
        app(DriveBackup::class)->sync('handmatig');

        $this->assertSame(['aquatech-20261212-031500.dump.enc', 'aquatech-20261212-031500.dump.enc.hmac'], $this->uploads);
        $this->assertCount(1, app(DriveSettings::class)->state()['uploaded']);
    }

    public function test_a_drive_folder_too_large_to_list_fails_instead_of_uploading_all_again(): void
    {
        $this->connect();
        $this->dump('aquatech-20261212-031500.dump.enc', 'nieuw');
        $pages = 0;
        Http::fake(function (Request $request) use (&$pages) {
            if ($request->url() === DriveClient::TOKEN) {
                return Http::response(['access_token' => 'access-1', 'expires_in' => 3600]);
            }
            if (str_contains(urldecode($request->url()), 'in parents and trashed=false') && ! str_contains(urldecode($request->url()), 'mimeType')) {
                $pages++;

                return Http::response(['files' => [], 'nextPageToken' => 'meer']);
            }

            return Http::response(['id' => 'map-1', 'trashed' => false, 'files' => [['id' => 'map-1']]]);
        });

        $result = app(DriveBackup::class)->sync('handmatig');

        $this->assertSame('too_many_files', $result['code'] ?? null);
        $this->assertSame(200, $pages);
        $this->assertSame([], $result['uploaded']);
    }
}
