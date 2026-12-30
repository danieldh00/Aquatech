<?php

namespace Tests\Feature\Domains\Backups;

use App\Domains\Backups\CloudArchive;
use App\Domains\Backups\DriveBackup;
use App\Domains\Backups\DriveClient;
use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\KeyProof;
use App\Domains\Backups\Pull\BackupPullToken;
use App\Domains\Backups\Pull\RequireBackupPullToken;
use App\Domains\Backups\RestoreTest;
use App\Domains\Monitoring\MonitoringChecks;
use App\Domains\Monitoring\MonitoringSettings;
use App\Domains\Settings\Settings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Backups in the cloud and the restore test on the home Proxmox (ADR 0165): WAL files and base backups copied to Drive
 * and pruned there, the host told what is on Drive, the pull API behind its own token, the reported restore-test
 * results, and the Bewaking check of the WAL archive. Google is faked; nothing leaves the test.
 */
final class CloudArchiveTest extends TestCase
{
    use RefreshDatabase;

    private const string BASE_OLD = 'base-20261201-020000-000000010000000000000002.tar.enc';

    private const string BASE_MID = 'base-20261208-020000-000000010000000000000010.tar.enc';

    private const string BASE_NEW = 'base-20261215-020000-000000010000000000000020.tar.enc';

    private string $directory;

    private string $status;

    private string $request;

    private string $token;

    /** @var array<string, array{id: string, name: string, parent: string, body: string}> files "on Drive" by id */
    private array $drive = [];

    /** @var list<string> names uploaded during the test */
    private array $uploads = [];

    /** @var list<string> ids deleted during the test */
    private array $deleted = [];

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-21 21:00:00');
        $root = sys_get_temp_dir().'/cloud-archive-test-'.bin2hex(random_bytes(4));
        $this->directory = $root.'/backups';
        $this->status = $root.'/status';
        $this->request = $root.'/request';
        foreach ([$this->directory.'/wal', $this->directory.'/base', $this->status, $this->request] as $directory) {
            File::ensureDirectoryExists($directory);
        }
        config(['filesystems.server_backups' => $this->directory, 'filesystems.update_status' => $this->status, 'filesystems.update_request' => $this->request]);
        Http::preventStrayRequests();
        foreach ([true, false] as $valid) {
            RequireBackupPullToken::limiter()->clear(RequireBackupPullToken::key('127.0.0.1', $valid));
        }
        Cache::store('file')->forget(BackupPullToken::CACHE_KEY);
        $this->token = app(BackupPullToken::class)->generate();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->directory));
        Cache::store('file')->forget(BackupPullToken::CACHE_KEY);
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_names_and_the_wal_a_replay_needs(): void
    {
        $this->assertSame('wal', CloudArchive::kindOf('wal-000000010000000000000003.gz.enc'));
        $this->assertSame('wal', CloudArchive::kindOf('wal-00000002.history.gz.enc.hmac'));
        $this->assertSame('base', CloudArchive::kindOf(self::BASE_NEW));
        $this->assertNull(CloudArchive::kindOf('wal-../../etc/passwd'));
        $this->assertNull(CloudArchive::kindOf('hub-20261221-013000.dump.enc'));
        $this->assertSame('000000010000000000000020', CloudArchive::startSegment(self::BASE_NEW));
        $this->assertSame(
            ['wal-000000010000000000000020.gz.enc', 'wal-000000010000000000000021.gz.enc', 'wal-00000002.history.gz.enc'],
            CloudArchive::walFrom(['wal-000000010000000000000021.gz.enc', 'wal-00000002.history.gz.enc', 'wal-000000010000000000000019.gz.enc', 'wal-000000010000000000000020.gz.enc'], '000000010000000000000020'),
        );
    }

    public function test_the_drive_round_copies_wal_and_base_backups_prunes_and_reports_to_the_host(): void
    {
        $this->connect();
        $this->local('base', self::BASE_NEW);
        $this->local('wal', 'wal-000000010000000000000021.gz.enc');
        $this->local('wal', 'wal-000000010000000000000022.gz.enc');
        // Already on Drive: two older base backups and WAL from before and after the oldest kept one.
        $this->onDrive('map-base', self::BASE_OLD);
        $this->onDrive('map-base', self::BASE_MID);
        $this->onDrive('map-wal', 'wal-000000010000000000000003.gz.enc');
        $this->onDrive('map-wal', 'wal-000000010000000000000011.gz.enc');
        $this->onDrive('map-wal', 'wal-00000002.history.gz.enc');
        // Nightly dumps: one still to upload, one on Drive, one on Drive without its .hmac (does not count as copied).
        file_put_contents($this->directory.'/hub-20261221-013000.dump.enc', 'dump');
        file_put_contents($this->directory.'/hub-20261221-013000.dump.enc.hmac', 'hmac');
        $this->onDrive('map-1', 'hub-20261220-013000.dump.enc');
        $this->onDrive('map-1', 'hub-20261219-013000.dump.enc');
        unset($this->drive['id-hub-20261219-013000.dump.enc.hmac']);
        $this->fakeGoogle();

        app(DriveBackup::class)->sync('handmatig');

        $this->assertEqualsCanonicalizing([
            'hub-20261221-013000.dump.enc', 'hub-20261221-013000.dump.enc.hmac',
            self::BASE_NEW, self::BASE_NEW.'.hmac',
            'wal-000000010000000000000021.gz.enc', 'wal-000000010000000000000021.gz.enc.hmac',
            'wal-000000010000000000000022.gz.enc', 'wal-000000010000000000000022.gz.enc.hmac',
        ], $this->uploads);
        // keep_days 10: the base of 1 December is beyond it and not among the newest two; WAL before the 8 December base goes.
        $this->assertContains('id-'.self::BASE_OLD, $this->deleted);
        $this->assertContains('id-'.self::BASE_OLD.'.hmac', $this->deleted);
        $this->assertContains('id-wal-000000010000000000000003.gz.enc', $this->deleted);
        $this->assertNotContains('id-wal-000000010000000000000011.gz.enc', $this->deleted);
        $this->assertNotContains('id-wal-00000002.history.gz.enc', $this->deleted);
        $this->assertNotContains('id-'.self::BASE_MID, $this->deleted);

        $report = json_decode((string) file_get_contents($this->request.'/drive-gekopieerd.json'), true);
        $this->assertIsArray($report);
        $names = $report['names'] ?? null;
        $this->assertIsArray($names);
        $this->assertContains(self::BASE_NEW, $names);
        $this->assertContains('wal-000000010000000000000022.gz.enc', $names);
        $this->assertContains('hub-20261221-013000.dump.enc', $names);
        $this->assertContains('hub-20261220-013000.dump.enc', $names);
        $this->assertNotContains('hub-20261219-013000.dump.enc', $names, 'without its .hmac it does not count');
        $this->assertNotContains(self::BASE_OLD, $names);
        $this->assertNotContains('wal-000000010000000000000003.gz.enc', $names);
    }

    public function test_the_overview_says_whether_the_server_has_a_wal_archive(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('host.wal', null);

        $this->walStatus(['not_on_drive' => 4, 'not_on_drive_oldest_minutes' => 400]);
        $this->getJson('/api/admin/backups')->assertOk()
            ->assertJsonPath('host.wal', ['not_on_drive' => 4, 'not_on_drive_oldest_minutes' => 400, 'checked_at' => '2026-12-21T20:58:00Z']);
    }

    public function test_the_pull_api_needs_its_own_token(): void
    {
        $this->getJson('/api/backups/latest?kind=dump')->assertUnauthorized();
        $this->getJson('/api/backups/latest?kind=dump', ['Authorization' => 'Bearer '.str_repeat('0', 64)])->assertUnauthorized();
        $this->postJson('/api/backups/restore-test-result', [])->assertUnauthorized();
        $this->postJson('/api/backups/copy-result', [])->assertUnauthorized();
        $this->get('/api/backups/files/hub-20261221-013000.dump.enc')->assertUnauthorized();
        // A user session is no token.
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/backups/latest?kind=dump')->assertUnauthorized();
    }

    public function test_the_token_is_made_by_beheer_and_shown_once(): void
    {
        $this->postJson('/api/admin/backups/pull-token')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/admin/backups/pull-token')->assertForbidden();
        $this->getJson('/api/admin/backups/pull-token')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups/pull-token')->assertOk()->assertJsonPath('set', true)->assertJsonMissingPath('hash');
        $made = $this->postJson('/api/admin/backups/pull-token')->assertCreated()->json('token');
        $this->assertIsString($made);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $made);
        $this->assertStringNotContainsString($made, (string) json_encode((new Settings)->array('backupPullApi')));
        // The old token stops working at once; the new one works.
        $this->getJson('/api/backups/latest?kind=dump', $this->auth())->assertUnauthorized();
        $this->getJson('/api/backups/latest?kind=dump', ['Authorization' => 'Bearer '.$made])->assertNotFound();
    }

    public function test_latest_lists_the_newest_dump_and_the_wal_for_a_replay(): void
    {
        $this->getJson('/api/backups/latest?kind=alles', $this->auth())->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->getJson('/api/backups/latest?kind=dump', $this->auth())->assertNotFound();

        file_put_contents($this->directory.'/hub-20261220-013000.dump.enc', 'oud');
        file_put_contents($this->directory.'/hub-20261221-013000.dump.enc', 'nieuw');
        file_put_contents($this->directory.'/aquatech-20261221-013000.dump.enc', 'oude app');
        $this->getJson('/api/backups/latest?kind=dump', $this->auth())->assertOk()
            ->assertJsonPath('file.name', 'hub-20261221-013000.dump.enc')
            ->assertJsonPath('file.size', 5)
            ->assertJsonPath('wal', [])
            ->assertJsonPath('production.build', '')
            ->assertJsonStructure(['production' => ['tables', 'migrations']]);
        // The commit of the running image, for the restore test to migrate with production's version (TAK-0329).
        config(['app.version' => '0.0.0-'.str_repeat('a1', 20)]);
        $this->getJson('/api/backups/latest?kind=dump', $this->auth())->assertOk()->assertJsonPath('production.build', str_repeat('a1', 20));
        config(['app.version' => '1.2.3']);

        $this->local('base', self::BASE_MID);
        $this->local('base', self::BASE_NEW);
        $this->local('wal', 'wal-000000010000000000000019.gz.enc');
        $this->local('wal', 'wal-000000010000000000000020.gz.enc');
        $this->local('wal', 'wal-000000010000000000000021.gz.enc');
        $this->getJson('/api/backups/latest?kind=base', $this->auth())->assertOk()
            ->assertJsonPath('file.name', self::BASE_NEW)
            ->assertJsonPath('wal', ['wal-000000010000000000000020.gz.enc', 'wal-000000010000000000000021.gz.enc']);
    }

    public function test_files_are_streamed_only_for_backup_names(): void
    {
        file_put_contents($this->directory.'/hub-20261221-013000.dump.enc', 'versleuteld');
        file_put_contents($this->directory.'/hub-20261221-013000.dump.enc.hmac', 'abc');
        file_put_contents($this->directory.'/aquatech-20261221-013000.dump.enc', 'oude app');
        file_put_contents($this->directory.'/hersteltest.json', '{}');
        $this->local('wal', 'wal-000000010000000000000020.gz.enc');

        $response = $this->get('/api/backups/files/hub-20261221-013000.dump.enc', $this->auth())->assertOk();
        $this->assertSame('versleuteld', $response->streamedContent());
        $this->assertSame('abc', $this->get('/api/backups/files/hub-20261221-013000.dump.enc.hmac', $this->auth())->assertOk()->streamedContent());
        $this->assertSame('inhoud van wal-000000010000000000000020.gz.enc', $this->get('/api/backups/files/wal-000000010000000000000020.gz.enc', $this->auth())->assertOk()->streamedContent());
        $this->get('/api/backups/files/aquatech-20261221-013000.dump.enc', $this->auth())->assertNotFound();
        $this->get('/api/backups/files/hersteltest.json', $this->auth())->assertNotFound();
        $this->get('/api/backups/files/hub-20261222-013000.dump.enc', $this->auth())->assertNotFound();
        $this->get('/api/backups/files/..%2Fsecrets', $this->auth())->assertNotFound();
    }

    public function test_a_file_no_longer_on_the_server_comes_from_drive(): void
    {
        $this->connect();
        $this->onDrive('map-wal', 'wal-000000010000000000000011.gz.enc');
        $this->fakeGoogle();

        $response = $this->get('/api/backups/files/wal-000000010000000000000011.gz.enc', $this->auth())->assertOk();
        $this->assertSame('inhoud van wal-000000010000000000000011.gz.enc', $response->streamedContent());
        $this->assertSame([], glob(storage_path('app/private/backup-pull/*')) ?: [], 'the temporary download is removed after sending');
    }

    public function test_the_proxmox_reports_restore_test_runs(): void
    {
        $this->postJson('/api/backups/restore-test-result', ['state' => 'kapot', 'kind' => 'dump'], $this->auth())
            ->assertUnprocessable()->assertJsonValidationErrors(['state', 'started_at']);

        $run = ['state' => 'bezig', 'trigger' => 'gepland', 'kind' => 'dump', 'started_at' => '2026-12-21T04:30:00Z', 'finished_at' => '', 'backup_name' => '', 'backup_at' => '', 'message' => '', 'total_seconds' => 0, 'steps' => [], 'checks' => [], 'tables' => ['backup' => 0, 'production' => 0], 'migrations' => ['backup' => 0, 'production' => 0]];
        $this->postJson('/api/backups/restore-test-result', $run, $this->auth())->assertCreated()->assertJsonPath('state', 'bezig');
        $done = [...$run, 'state' => 'geslaagd', 'finished_at' => '2026-12-21T04:36:00Z', 'backup_name' => 'hub-20261221-013000.dump.enc', 'message' => 'Teruggezet.', 'total_seconds' => 360,
            'steps' => [['name' => 'terugzetten', 'seconds' => 200, 'ok' => true]], 'checks' => [['name' => 'Dump teruggezet', 'ok' => true]], 'tables' => ['backup' => 40, 'production' => 40]];
        $this->postJson('/api/backups/restore-test-result', $done, $this->auth())->assertCreated();
        $replay = [...$done, 'kind' => 'keten', 'started_at' => '2026-12-21T04:37:00Z', 'finished_at' => '2026-12-21T04:45:00Z'];
        $this->postJson('/api/backups/restore-test-result', $replay, $this->auth())->assertCreated();

        $restoreTest = app(RestoreTest::class);
        $this->assertSame('keten', $restoreTest->last()['kind'] ?? null);
        $history = $restoreTest->history();
        $this->assertCount(1, $history, 'the bezig report was replaced by its outcome');
        $this->assertSame('geslaagd', $history[0]['state']);
        $this->assertSame(40, $history[0]['tables']['backup']);

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('restore_test.kind', 'keten');
    }

    public function test_the_copies_at_home_report_each_round(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->getJson('/api/admin/backups')->assertOk()->assertJsonPath('copy', null);
        $this->assertTrue($this->walCheck('kopie-thuis')['skip'] ?? false, 'never set up: nothing to check');

        $this->postJson('/api/backups/copy-result', ['state' => 'kapot', 'newest_dump' => '../x', 'dumps' => -1], $this->auth())
            ->assertUnprocessable()->assertJsonValidationErrors(['state', 'newest_dump', 'dumps', 'used_mb']);
        $round = ['state' => 'ok', 'message' => '', 'newest_dump' => 'hub-20261221-013000.dump.enc', 'newest_base' => self::BASE_NEW, 'dumps' => 4, 'bases' => 2, 'wal' => 31, 'used_mb' => 900, 'free_mb' => 20000];
        $this->postJson('/api/backups/copy-result', $round, $this->auth())->assertNoContent();
        $this->assertTrue($this->walCheck('kopie-thuis')['ok']);

        // A failed round keeps the moment of the last good one; only after a day it is a warning, with the reason.
        CarbonImmutable::setTestNow('2026-12-22 20:00:00');
        $this->postJson('/api/backups/copy-result', [...$round, 'state' => 'fout', 'message' => 'De schijf van de VM is te vol.'], $this->auth())->assertNoContent();
        $this->assertTrue($this->walCheck('kopie-thuis')['ok']);
        $this->actingAs($admin)->getJson('/api/admin/backups')->assertJsonPath('copy.state', 'fout')->assertJsonPath('copy.last_ok_at', '2026-12-21T21:00:00Z')
            ->assertJsonPath('copy.dumps', 4)->assertJsonPath('copy.overdue', false);
        CarbonImmutable::setTestNow('2026-12-22 22:00:00');
        $late = $this->walCheck('kopie-thuis');
        $this->assertSame('waarschuwing', $late['severity'] ?? null);
        $this->assertStringContainsString('te vol', $this->copyMessage());
        $this->actingAs($admin)->getJson('/api/admin/backups')->assertJsonPath('copy.overdue', true);

        // Silent after a failed round: the old reason says nothing about now.
        CarbonImmutable::setTestNow('2026-12-24 22:00:00');
        $this->assertStringContainsString('meldt zich niet meer', $this->copyMessage());
    }

    public function test_a_copy_that_never_succeeded_only_warns_after_a_day(): void
    {
        $round = ['state' => 'fout', 'message' => 'Er mist een WAL-bestand.', 'dumps' => 0, 'bases' => 0, 'wal' => 0, 'used_mb' => 0, 'free_mb' => 20000];
        $this->postJson('/api/backups/copy-result', [...$round, 'message' => ''], $this->auth())->assertUnprocessable()->assertJsonValidationErrors(['message']);
        $this->postJson('/api/backups/copy-result', [...$round, 'dumps' => '4'], $this->auth())->assertUnprocessable()->assertJsonValidationErrors(['dumps']);
        $this->postJson('/api/backups/copy-result', $round, $this->auth())->assertNoContent();
        $this->assertTrue($this->walCheck('kopie-thuis')['ok']);

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addHours(25));
        $this->postJson('/api/backups/copy-result', $round, $this->auth())->assertNoContent();
        $this->assertStringContainsString('mist een WAL-bestand', $this->copyMessage());
    }

    public function test_the_keys_at_home_are_compared_with_those_of_the_server(): void
    {
        $admin = User::factory()->admin()->create();
        $round = ['state' => 'ok', 'message' => '', 'dumps' => 1, 'bases' => 1, 'wal' => 0, 'used_mb' => 1, 'free_mb' => 20000];
        $master = 'a1b2c3d4e5f6';
        file_put_contents($this->status.'/back-ups.json', (string) json_encode(['chains' => [], 'master_key' => $master]));
        $this->actingAs($admin)->getJson('/api/admin/backups')->assertOk()->assertJsonPath('host.keys_home', null);
        $this->assertTrue($this->walCheck('sleutels-thuis')['skip'] ?? false, 'no copies at home: nothing to compare');

        // An older script does not send them; a key instead of a fingerprint is refused.
        $this->postJson('/api/backups/copy-result', $round, $this->auth())->assertNoContent();
        $this->actingAs($admin)->getJson('/api/admin/backups')->assertJsonPath('host.keys_home', ['master' => 'onbekend', 'app' => 'onbekend']);
        $this->assertTrue($this->walCheck('sleutels-thuis')['skip'] ?? false);
        $this->postJson('/api/backups/copy-result', [...$round, 'app_key' => 'base64:'.str_repeat('k', 43).'='], $this->auth())
            ->assertUnprocessable()->assertJsonValidationErrors(['app_key']);

        $same = [...$round, 'master_key' => $master, 'app_key' => KeyProof::fingerprint()];
        $this->postJson('/api/backups/copy-result', $same, $this->auth())->assertNoContent();
        $this->actingAs($admin)->getJson('/api/admin/backups')->assertJsonPath('host.keys_home', ['master' => 'gelijk', 'app' => 'gelijk'])->assertJsonMissingPath('copy.app_key');
        $this->assertTrue($this->walCheck('sleutels-thuis')['ok']);

        $this->postJson('/api/backups/copy-result', [...$same, 'app_key' => '000000000000'], $this->auth())->assertNoContent();
        $this->actingAs($admin)->getJson('/api/admin/backups')->assertJsonPath('host.keys_home', ['master' => 'gelijk', 'app' => 'anders']);
        $this->assertStringContainsString('app-sleutel op de Proxmox is een andere', $this->message('sleutels-thuis'));
        $this->assertTrue($this->walCheck('kopie-thuis')['ok'], 'the copies themselves are fine');

        // The app key was skipped at home: the master key still counts.
        $this->postJson('/api/backups/copy-result', [...$same, 'master_key' => '000000000000', 'app_key' => ''], $this->auth())->assertNoContent();
        $this->actingAs($admin)->getJson('/api/admin/backups')->assertJsonPath('host.keys_home', ['master' => 'anders', 'app' => 'onbekend']);
        $this->assertStringContainsString('hoofdsleutel op de Proxmox is een andere', $this->message('sleutels-thuis'));
    }

    private function copyMessage(): string
    {
        return $this->message('kopie-thuis');
    }

    private function message(string $check): string
    {
        $message = $this->walCheck($check)['message'] ?? null;
        $this->assertIsString($message);

        return $message;
    }

    public function test_bewaking_checks_the_wal_archive(): void
    {
        $this->assertTrue($this->walCheck()['skip'] ?? false, 'no wal.json: nothing to check (apps01)');

        $this->walStatus([]);
        $this->assertTrue($this->walCheck()['ok']);

        $this->walStatus(['archive_mode' => 'off']);
        $this->assertSame('fout', $this->walCheck()['severity'] ?? null);

        $this->walStatus(['failed_count' => 2, 'last_failed_at' => '2026-12-21T20:57:00Z']);
        $this->assertStringContainsString('archive_command faalt', $this->walMessage());

        $this->walStatus(['checked_at' => '2026-12-21T19:00:00Z']);
        $this->assertStringContainsString('0021', $this->walMessage());

        $this->walStatus(['not_on_drive' => 4, 'not_on_drive_oldest_minutes' => 400]);
        $this->assertSame('waarschuwing', $this->walCheck()['severity'] ?? null);
        $this->assertStringContainsString('Google Drive', $this->walMessage());
    }

    private function walMessage(): string
    {
        $message = $this->walCheck()['message'] ?? '';

        return is_string($message) ? $message : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function walCheck(string $key = 'wal-archief'): array
    {
        foreach (app(MonitoringChecks::class)->all() as $check) {
            if ($check['key'] === $key) {
                return ($check['run'])(app(MonitoringSettings::class)->config());
            }
        }
        $this->fail("check {$key} missing");
    }

    /**
     * @param  array<string, mixed>  $patch
     */
    private function walStatus(array $patch): void
    {
        file_put_contents($this->status.'/wal.json', json_encode([
            'archive_mode' => 'on', 'archived_count' => 10, 'failed_count' => 0, 'last_archived_at' => '2026-12-21T20:55:00Z', 'last_failed_at' => '',
            'spool_files' => 0, 'spool_oldest_minutes' => 0, 'newest_shipped_at' => '2026-12-21T20:55:00Z', 'newest_base' => self::BASE_NEW,
            'not_on_drive' => 1, 'not_on_drive_oldest_minutes' => 20, 'error' => '', 'checked_at' => '2026-12-21T20:58:00Z', ...$patch,
        ]));
    }

    /**
     * @return array<string, string>
     */
    private function auth(): array
    {
        return ['Authorization' => 'Bearer '.$this->token];
    }

    /** A WAL file or base backup in the mirror, with its .hmac. */
    private function local(string $kind, string $name): void
    {
        file_put_contents($this->directory.'/'.$kind.'/'.$name, 'inhoud van '.$name);
        file_put_contents($this->directory.'/'.$kind.'/'.$name.'.hmac', 'hmac van '.$name);
    }

    /** A file and its .hmac in a Drive folder. */
    private function onDrive(string $parent, string $name): void
    {
        foreach ([$name, $name.'.hmac'] as $file) {
            $this->drive['id-'.$file] = ['id' => 'id-'.$file, 'name' => $file, 'parent' => $parent, 'body' => 'inhoud van '.$file];
        }
    }

    private function connect(): void
    {
        (new Settings)->set('appPublicUrl', 'https://hub.example.nl/');
        $drive = app(DriveSettings::class);
        $drive->saveConfig(['enabled' => true, 'client_id' => '123-abc.apps.googleusercontent.com', 'keep_days' => 10]);
        $drive->setClientSecret('GOCSPX-geheim');
        $drive->setRefreshToken('refresh-token');
        $drive->saveState(['folder_id' => 'map-1', 'folder_name' => 'AquaTech back-ups']);
    }

    /** A small Google with a back-up folder and its subfolders `wal` and `base`. */
    private function fakeGoogle(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();
            $decoded = urldecode($url);
            if ($url === DriveClient::TOKEN) {
                return Http::response(['access_token' => 'access-1', 'expires_in' => 3600]);
            }
            if (str_starts_with($url, DriveClient::UPLOAD.'/files?uploadType=resumable')) {
                $data = $request->data();
                $parents = is_array($data['parents'] ?? null) ? $data['parents'] : [];
                $parent = is_string($parents[0] ?? null) ? $parents[0] : '';
                $name = is_string($data['name'] ?? null) ? $data['name'] : '';

                return Http::response([], 200, ['Location' => DriveClient::UPLOAD.'/files?upload_id='.rawurlencode($parent.'|'.$name)]);
            }
            if (str_starts_with($url, DriveClient::UPLOAD.'/files?upload_id=')) {
                [$parent, $name] = explode('|', rawurldecode(substr($url, strlen(DriveClient::UPLOAD.'/files?upload_id='))), 2);
                $this->uploads[] = $name;
                $this->drive['id-'.$name] = ['id' => 'id-'.$name, 'name' => $name, 'parent' => $parent, 'body' => $request->body()];

                return Http::response(['id' => 'id-'.$name, 'size' => (string) strlen($request->body())]);
            }
            if ($request->method() === 'GET' && str_starts_with($url, DriveClient::API.'/files?')) {
                if (str_contains($decoded, "mimeType='application/vnd.google-apps.folder'")) {
                    foreach (['wal', 'base'] as $kind) {
                        if (str_contains($decoded, "name='{$kind}'")) {
                            return Http::response(['files' => [['id' => 'map-'.$kind]]]);
                        }
                    }

                    return Http::response(['files' => [['id' => 'map-1']]]);
                }
                preg_match("/'([\\w-]+)' in parents/", $decoded, $match);
                $files = array_values(array_map(static fn (array $file): array => ['id' => $file['id'], 'name' => $file['name'], 'size' => (string) strlen($file['body']), 'sha256Checksum' => ''],
                    array_filter($this->drive, static fn (array $file): bool => $file['parent'] === ($match[1] ?? ''))));

                return Http::response(['files' => $files]);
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
                if (isset($this->drive[$id])) {
                    return Http::response($this->drive[$id]['body']);
                }

                return Http::response(['error' => ['message' => 'niet gevonden']], 404);
            }

            return Http::response(['error' => 'onbekend adres in de test: '.$url], 500);
        });
    }

    public function test_bewaking_checks_the_archive_and_the_weekly_trial_of_the_shared_server(): void
    {
        $this->sharedArchive();
        $this->assertTrue($this->walCheck()['ok']);

        $this->sharedArchive(['archiving' => 'fout', 'lastFailedAt' => '2026-12-21T20:50:00Z']);
        $this->assertStringContainsString('niet archiveren', $this->walMessage());
        $this->sharedArchive(['archiving' => 'uit']);
        $this->assertSame('fout', $this->walCheck()['severity'] ?? null);
        $this->sharedArchive(['updatedAt' => '2026-12-21T18:00:00Z']);
        $this->assertStringContainsString('niet bijgewerkt', $this->walMessage());
        $this->sharedArchive(['lastBase' => ['name' => 'base', 'at' => '2026-12-19T02:15:00Z', 'bytes' => 1]]);
        $this->assertStringContainsString('basisback-up', $this->walMessage());

        $this->sharedArchive(trial: ['state' => 'mislukt', 'message' => 'WAL-bestand ontbreekt.']);
        $this->assertStringContainsString('WAL-bestand ontbreekt.', $this->walMessage());
        $this->sharedArchive(trial: ['finishedAt' => '2026-12-10T04:00:00Z']);
        $this->assertSame('waarschuwing', $this->walCheck()['severity'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $patch
     * @param  array<string, mixed>  $trial
     */
    private function sharedArchive(array $patch = [], array $trial = []): void
    {
        file_put_contents($this->status.'/wal-archive.json', json_encode([
            'updatedAt' => '2026-12-21T20:50:00Z', 'archiving' => 'ok', 'lastArchivedAt' => '2026-12-21T20:49:00Z', 'lastFailedAt' => '',
            'lastBase' => ['name' => 'base-20261221-031500.tar.gz.enc', 'at' => '2026-12-21T02:15:00Z', 'bytes' => 10], 'message' => '', ...$patch,
        ]));
        file_put_contents($this->status.'/pitr-test.json', json_encode(['state' => 'geslaagd', 'finishedAt' => '2026-12-20T04:00:00Z', 'message' => 'Goed.', ...$trial]));
    }
}
