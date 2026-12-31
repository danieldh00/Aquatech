<?php

namespace Tests\Feature\Domains\Monitoring;

use App\Domains\Backups\RestoreTest;
use App\Domains\Monitoring\ErrorRetention;
use App\Domains\Monitoring\Monitor;
use App\Domains\Monitoring\MonitorIncident;
use App\Domains\Monitoring\MonitoringMail;
use App\Domains\Monitoring\MonitoringSettings;
use App\Domains\Settings\Settings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Bewaking (ADR 0116) and the retention of error lines (ADR 0117): incidents (one open per check), notices on open,
 * reminder, escalation and recovery, a failed notice in notify_error, the heartbeat, the start grace, the screen
 * (right `beheer` only) and the daily clean-up. Outside services are faked; nothing leaves the test.
 */
final class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    private const string WEBHOOK = 'https://hooks.slack.com/services/T000/B000/geheim';

    private const string HEARTBEAT = 'https://hc-ping.com/1234-abcd';

    /** @var list<string> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-12 10:00:00');
        config(['filesystems.server_backups' => null]);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $this->calls[] = $request->method().' '.$request->url();
            if (str_contains($request->url(), 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'token', 'expires_in' => 3600]);
            }

            return Http::response('OK');
        });
        $settings = new Settings;
        $settings->set('mailGraphTenantId', 'aquatech.onmicrosoft.com');
        $settings->set('mailGraphClientId', '11111111-2222-3333-4444-555555555555');
        $settings->set('mailSender', 'info@aquatech.nl');
        $settings->set('mailGraphSecret', 'graph-geheim-123');
        $settings->set('appPublicUrl', 'https://hub.example.nl/app/');
        (new MonitoringSettings($settings))->save(['recipients' => ['beheer@aquatech.nl'], 'webhook_url' => self::WEBHOOK, 'heartbeat_url' => self::HEARTBEAT]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_everything_needs_beheer(): void
    {
        $this->getJson('/api/admin/monitoring')->assertUnauthorized();
        $this->postJson('/api/admin/monitoring/run')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/admin/monitoring')->assertForbidden();
        $this->putJson('/api/admin/monitoring/config', [])->assertForbidden();
        $this->postJson('/api/admin/monitoring/run')->assertForbidden();
        $this->postJson('/api/admin/monitoring/test')->assertForbidden();
        $this->getJson('/api/admin/monitoring/incidents')->assertForbidden();
        $this->get('/api/admin/monitoring/incidents.xlsx')->assertForbidden();
    }

    public function test_a_failing_check_opens_one_incident_and_notifies_once(): void
    {
        $this->stuckJob();
        $monitor = $this->monitor();
        $monitor->runRound(force: true);

        $incident = MonitorIncident::query()->where('check_key', 'wachtrij')->sole();
        $this->assertSame(['open', 'fout', 1], [$incident->state, $incident->severity, $incident->occurrences]);
        $this->assertNotNull($incident->notified_at);
        $this->assertSame('', $incident->notify_error);
        Mail::assertSent(MonitoringMail::class, fn (MonitoringMail $mail): bool => $mail->hasTo('beheer@aquatech.nl')
            && str_contains($mail->mailSubject, 'Storing: Wachtrij')
            && str_contains($mail->body, 'https://hub.example.nl/app/beheer/systeem/bewaking'));
        $this->assertContains('POST '.self::WEBHOOK, $this->calls);
        $this->assertContains('GET '.self::HEARTBEAT.'/fail', $this->calls, 'an open error makes the heartbeat report a failure');

        CarbonImmutable::setTestNow('2026-12-12 10:05:00');
        $monitor->runRound(force: true);
        $this->assertSame(1, MonitorIncident::query()->count(), 'still one open incident');
        $this->assertSame(2, MonitorIncident::query()->sole()->occurrences);
        Mail::assertSentCount(1);

        CarbonImmutable::setTestNow('2026-12-13 10:10:00');
        $monitor->runRound(force: true);
        Mail::assertSent(MonitoringMail::class, fn (MonitoringMail $mail): bool => str_contains($mail->mailSubject, 'Herinnering'));

        DB::table('jobs')->delete();
        $monitor->runRound(force: true);
        $incident->refresh();
        $this->assertSame('opgelost', $incident->state);
        $this->assertNotNull($incident->resolved_notified_at);
        Mail::assertSent(MonitoringMail::class, fn (MonitoringMail $mail): bool => str_contains($mail->mailSubject, 'Opgelost'));
        $this->assertSame('GET '.self::HEARTBEAT, end($this->calls));
    }

    public function test_a_warning_that_becomes_an_error_is_notified_again(): void
    {
        $monitor = $this->monitor();
        $monitor->report('eigen', false, 'Eigen controle', 'waarschuwing', 'Iets schuurt.');
        $monitor->report('eigen', false, 'Eigen controle', 'waarschuwing', 'Iets schuurt.');
        Mail::assertSentCount(1);
        $monitor->report('eigen', false, 'Eigen controle', 'fout', 'Nu echt stuk.');
        Mail::assertSentCount(2);
        $this->assertSame('fout', MonitorIncident::query()->sole()->severity);
    }

    public function test_a_failed_notice_is_kept_on_the_incident_and_never_becomes_an_incident(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['hooks.slack.com/*' => Http::response('nee', 500), '*' => Http::response('OK')]);
        $incident = $this->monitor()->report('eigen', false, 'Eigen controle', 'fout', 'Stuk, token=supergeheim');

        $this->assertNotNull($incident);
        $this->assertSame('Webhook: Het adres gaf status 500.', $incident->notify_error);
        $this->assertSame('Stuk, token=***', $incident->message, 'secrets never in the incident');
        $this->assertSame(1, MonitorIncident::query()->count());
    }

    public function test_muted_or_switched_off_checks_keep_the_incident_but_stay_silent(): void
    {
        (new MonitoringSettings(new Settings))->save(['muted' => ['eigen']]);
        $this->monitor()->report('eigen', false, 'Eigen controle', 'fout', 'Stuk.');
        Mail::assertNothingSent();
        $this->assertSame(1, MonitorIncident::query()->count());
    }

    public function test_the_first_two_minutes_only_the_heartbeat_goes_out(): void
    {
        $this->stuckJob();
        $summary = $this->monitor()->withUptime(fn (): float => 30.0)->runRound();
        $this->assertTrue($summary['grace'] ?? false);
        $this->assertSame(0, MonitorIncident::query()->count());
        $this->assertSame(['GET '.self::HEARTBEAT], $this->calls);

        $this->monitor()->withUptime(fn (): float => 600.0)->runRound();
        $this->assertSame(1, MonitorIncident::query()->where('check_key', 'wachtrij')->count());
    }

    public function test_a_round_only_runs_the_checks_that_are_due(): void
    {
        $monitor = $this->monitor()->withUptime(fn (): float => 600.0);
        $first = $monitor->runRound();
        CarbonImmutable::setTestNow('2026-12-12 10:05:00');
        $second = $monitor->runRound();
        $this->assertSame(25, $first['ran'], 'every check once on the first round (wal-archief included, ADR 0165)');
        $this->assertSame(3, $second['ran'], 'database, queue and failed jobs every 5 minutes');
    }

    public function test_the_screen_shows_checks_incidents_and_settings(): void
    {
        $this->stuckJob();
        $this->monitor()->runRound(force: true);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/monitoring')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('config.webhook_url', self::WEBHOOK)
            ->assertJsonPath('open.fout', 1)
            ->assertJsonPath('round_stale', false)
            ->assertJsonPath('mail_configured', true)
            ->assertJsonPath('webhook_hosts', ['hooks.slack.com'])
            ->assertJsonPath('open_incidents.0.key', 'wachtrij')
            ->assertJsonPath('checks.0.key', 'database')
            ->assertJsonPath('checks.0.status', 'ok')
            ->assertJsonPath('checks.11.key', 'wachtrij')
            ->assertJsonPath('checks.11.status', 'open')
            ->assertJsonMissingPath('open_incidents.0.tenant_id');

        $this->getJson('/api/admin/monitoring/incidents?state=open')->assertOk()->assertJsonCount(1, 'incidents')->assertJsonPath('next', null);
        $this->getJson('/api/admin/monitoring/incidents?state=kapot')->assertUnprocessable();
        $this->getJson('/api/admin/monitoring/incidents?limit=0')->assertUnprocessable();

        $export = $this->get('/api/admin/monitoring/incidents.xlsx')->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $export->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', (string) $export->getContent());
    }

    public function test_settings_are_validated_and_audited_without_addresses(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $valid = [
            'enabled' => true, 'recipients' => ['a@example.nl', 'b@example.nl'], 'webhook_url' => '', 'heartbeat_url' => self::HEARTBEAT,
            'notify_recovery' => false, 'reminder_hours' => 0, 'muted' => ['mollie'],
            'thresholds' => ['backup_max_hours' => 30, 'disk_min_free_pct' => 5, 'disk_min_free_mb' => 500, 'errors_per_hour' => 10, 'db_slow_ms' => 1000, 'queue_max_minutes' => 20],
        ];

        $this->putJson('/api/admin/monitoring/config', [...$valid, 'recipients' => ['geen-adres']])->assertUnprocessable()->assertJsonValidationErrors('recipients.0');
        $this->putJson('/api/admin/monitoring/config', [...$valid, 'webhook_url' => 'https://evil.example.com/hook'])->assertUnprocessable()->assertJsonValidationErrors('webhook_url');
        $this->putJson('/api/admin/monitoring/config', [...$valid, 'heartbeat_url' => 'http://hc-ping.com/1'])->assertUnprocessable()->assertJsonValidationErrors('heartbeat_url');
        $this->putJson('/api/admin/monitoring/config', [...$valid, 'thresholds' => ['db_slow_ms' => 1]])->assertUnprocessable();
        $this->putJson('/api/admin/monitoring/config', [...$valid, 'recipients' => array_fill(0, 6, 'a@example.nl')])->assertUnprocessable();

        $this->putJson('/api/admin/monitoring/config', $valid)->assertOk()
            ->assertJsonPath('config.recipients', ['a@example.nl', 'b@example.nl'])
            ->assertJsonPath('config.webhook_url', '')
            ->assertJsonPath('config.thresholds.queue_max_minutes', 20);
        $context = DB::table('audit_log')->where('event', 'bewaking_instellingen')->value('context');
        $this->assertIsString($context);
        $this->assertStringNotContainsString('hc-ping.com', $context);
        $this->assertStringContainsString('"heartbeat": true', $context);
    }

    public function test_run_now_and_the_test_notice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/monitoring/run')->assertOk()->assertJsonPath('ran', 25);

        $this->postJson('/api/admin/monitoring/test')->assertOk()
            ->assertJsonPath('mail.ok', true)
            ->assertJsonPath('webhook.ok', true)
            ->assertJsonPath('heartbeat.ok', true);
        Mail::assertSent(MonitoringMail::class, fn (MonitoringMail $mail): bool => str_contains($mail->mailSubject, 'Testmelding'));
        $this->assertSame(0, MonitorIncident::query()->count(), 'a test notice stores nothing');
        $this->assertTrue(DB::table('audit_log')->where('event', 'bewaking_testmelding')->exists());
    }

    public function test_without_mail_the_check_warns_and_mail_is_skipped(): void
    {
        $settings = new Settings;
        $settings->forget('mailGraphSecret');
        config(['services.microsoft_graph.client_secret' => '']);
        $this->monitor()->runRound(force: true);

        $incident = MonitorIncident::query()->where('check_key', 'mail')->sole();
        $this->assertSame('waarschuwing', $incident->severity);
        $this->assertSame('', $incident->notify_error, 'no mail set up is not a failed notice');
        Mail::assertNothingSent();
    }

    public function test_the_host_disk_and_a_skipped_backup_are_warned_before_updates_stop(): void
    {
        $status = sys_get_temp_dir().'/bewaking-status-'.bin2hex(random_bytes(4));
        mkdir($status);
        config(['filesystems.update_status' => $status]);
        $write = static function (int $freeMb, string $state) use ($status): void {
            file_put_contents($status.'/back-ups.json', json_encode([
                'chains' => [],
                'last' => ['state' => $state, 'message' => 'Back-up overgeslagen: te weinig vrije schijfruimte. Maak ruimte (servertaak 0010).', 'kind' => 'volledig', 'seconds' => 0, 'at' => '2026-12-12T09:00:00Z'],
                'space' => ['free_mb' => $freeMb, 'total_mb' => 100000, 'next_full_mb' => 6000, 'next_incremental_mb' => 600],
                'summarize_wal' => true,
                'checked_at' => '2026-12-12T09:00:00Z',
            ]));
        };

        // 10 GB free on a 100 GB disk (10%): above the 8 GB update limit, but within the 12 GB warning line (Melding: TAK-0311).
        $write(10000, 'overgeslagen');
        $this->monitor()->runRound(force: true);
        $disk = MonitorIncident::query()->where('check_key', 'schijf')->whereNull('resolved_at')->sole();
        $this->assertSame('waarschuwing', $disk->severity, 'below 12 GB warns before the 8 GB update limit');
        $this->assertStringContainsString('onder 8 GB worden updates geweigerd', $disk->message);
        $this->assertStringContainsString('ongeveer 6000 MB', $disk->message, 'names the next full backup');
        $this->assertStringContainsString('servertaak 0010', $disk->message);
        $backup = MonitorIncident::query()->where('check_key', 'fysieke-back-up')->whereNull('resolved_at')->sole();
        $this->assertSame('waarschuwing', $backup->severity, 'a skipped backup is a warning');

        $write(6000, 'mislukt');
        $this->monitor()->runRound(force: true);
        $this->assertSame('fout', MonitorIncident::query()->where('check_key', 'schijf')->whereNull('resolved_at')->sole()->severity, 'below the update limit is an error');
        $this->assertSame('fout', MonitorIncident::query()->where('check_key', 'fysieke-back-up')->whereNull('resolved_at')->sole()->severity);

        $write(60000, 'geslaagd');
        $this->monitor()->runRound(force: true);
        $this->assertSame(0, MonitorIncident::query()->whereIn('check_key', ['schijf', 'fysieke-back-up'])->whereNull('resolved_at')->count(), 'enough room and a good backup close both');
        array_map('unlink', glob($status.'/*') ?: []);
        rmdir($status);
    }

    public function test_a_stopped_backup_task_and_an_overdue_full_backup_are_reported(): void
    {
        $status = $this->statusDirectory();
        $write = static function (string $checkedAt, string $fullAt, int $freeMb = 60000) use ($status): void {
            file_put_contents($status.'/back-ups.json', json_encode([
                'chains' => [['id' => '20261205-020000', 'backups' => [['id' => '20261205-020000/20261205-020000-volledig', 'made_at' => $fullAt, 'size' => 9000]]]],
                'last' => ['state' => 'geslaagd', 'message' => 'Gemaakt.', 'kind' => 'incrementeel', 'seconds' => 3, 'at' => $checkedAt],
                'space' => ['free_mb' => $freeMb, 'total_mb' => 100000, 'next_full_mb' => 6000, 'next_incremental_mb' => 600],
                'summarize_wal' => true, 'checked_at' => $checkedAt,
            ]));
        };

        // The task stopped in September; its last run was good and the disk looked full then.
        $write('2026-09-01T09:00:00Z', '2026-09-01T01:00:00Z', 6000);
        $incident = $this->incident('fysieke-back-up');
        $this->assertSame('fout', $incident?->severity);
        $this->assertStringContainsString('Servertaak 0009', $incident->message);
        $this->assertStringNotContainsString('De server heeft 6000 MB vrij', (string) $this->incident('schijf')?->message, 'an old measurement of the disk says nothing');

        $write('2026-12-12T09:50:00Z', '2026-12-01T01:00:00Z');
        $this->assertSame('waarschuwing', $this->incident('fysieke-back-up')?->severity, 'the weekly full backup is overdue');

        $write('2026-12-12T09:50:00Z', '2026-12-06T01:00:00Z');
        $this->assertNull($this->incident('fysieke-back-up'));
    }

    public function test_an_old_base_backup_next_to_the_wal_archive_is_a_warning(): void
    {
        $status = $this->statusDirectory();
        $write = static function (string $base) use ($status): void {
            file_put_contents($status.'/wal.json', json_encode(['archive_mode' => 'on', 'newest_base' => $base, 'checked_at' => '2026-12-12T09:55:00Z', 'last_archived_at' => '2026-12-12T09:50:00Z']));
        };
        $write('base-20261130-020000-000000010000000000000003.tar.enc');
        $this->assertStringContainsString('basisback-up', (string) $this->incident('wal-archief')?->message);
        $write('base-20261206-020000-000000010000000000000009.tar.enc');
        $this->assertNull($this->incident('wal-archief'));
    }

    public function test_a_failed_restore_test_of_the_dump_is_not_hidden_by_the_test_after_it(): void
    {
        $tests = app(RestoreTest::class);
        $run = static fn (string $kind, string $state, string $at): array => ['kind' => $kind, 'state' => $state, 'started_at' => $at, 'finished_at' => $state === 'bezig' ? '' : $at, 'message' => 'De dump klopt niet met zijn .hmac.'];
        $tests->record($run('dump', 'mislukt', '2026-12-12T04:30:00Z'));
        $tests->record($run('keten', 'bezig', '2026-12-12T09:40:00Z'));
        $this->assertSame('fout', $this->incident('hersteltest')?->severity);
        $tests->record($run('keten', 'geslaagd', '2026-12-12T09:40:00Z'));
        $incident = $this->incident('hersteltest');
        $this->assertSame('fout', $incident?->severity);
        $this->assertStringContainsString('nachtelijke back-up', $incident->message);

        $tests->record($run('dump', 'geslaagd', '2026-12-12T09:50:00Z'));
        $this->assertNull($this->incident('hersteltest'));

        // Only one of the two still runs.
        CarbonImmutable::setTestNow('2026-12-23 10:00:00');
        $tests->record($run('keten', 'geslaagd', '2026-12-23T04:30:00Z'));
        $this->assertSame('waarschuwing', $this->incident('hersteltest')?->severity);
    }

    public function test_the_end_of_the_microsoft_secret_is_announced_a_month_before(): void
    {
        $settings = new Settings;
        $settings->set('mailGraphSecretUntil', '2027-02-01');
        $this->assertNull($this->incident('mail'));
        $settings->set('mailGraphSecretUntil', '2027-01-05');
        $incident = $this->incident('mail');
        $this->assertSame('waarschuwing', $incident?->severity);
        $this->assertStringContainsString('5 jan 2027', $incident->message);
    }

    public function test_the_end_of_the_sign_in_secret_is_announced_only_when_signing_in_with_microsoft_is_set_up(): void
    {
        $settings = new Settings;
        $settings->set('microsoftLoginSecretUntil', '2027-01-05');
        $this->assertNull($this->incident('microsoft-inloggen'));
        $settings->set('microsoftLoginTenantId', '0193a1c2-7d4e-7f00-8a00-00000000c001');
        $settings->set('microsoftLoginClientId', '0193a1c2-7d4e-7f00-8a00-00000000c002');
        $settings->set('microsoftLoginSecret', 'geheim-geheim');
        $this->assertStringContainsString('5 jan 2027', $this->incident('microsoft-inloggen')->message ?? '');
        $settings->set('microsoftLoginSecretUntil', '2027-02-01');
        $this->assertNull($this->incident('microsoft-inloggen'));
    }

    public function test_a_mailbox_of_the_aanvragen_that_stays_unread_is_announced(): void
    {
        $settings = new Settings;
        $settings->set('inquiryMailTenantId', '0193a1c2-7d4e-7f00-8a00-00000000c001');
        $settings->set('inquiryMailClientId', '0193a1c2-7d4e-7f00-8a00-00000000c002');
        $settings->set('inquiryMailSecret', 'geheim-geheim');
        $settings->set('inquiryMailState', ['aquatechshop' => ['read_at' => null, 'error' => 'Microsoft weigerde het.', 'failing_since' => now()->subMinutes(10)->toIso8601String()]]);
        $this->assertNull($this->incident('aanvraag-postvakken'));
        $settings->set('inquiryMailState', ['aquatechshop' => ['read_at' => null, 'error' => 'Microsoft weigerde het.', 'failing_since' => now()->subHour()->toIso8601String()]]);
        $this->assertStringContainsString('aanvraag@aquatechshop.nl', $this->incident('aanvraag-postvakken')->message ?? '');
        $settings->set('inquiryMailState', []);
        $settings->set('inquiryMailSecretUntil', '2027-01-05');
        $this->assertStringContainsString('5 jan 2027', $this->incident('aanvraag-postvakken')->message ?? '');
    }

    /**
     * The open incident of a check after a new round.
     *
     * @phpstan-impure
     */
    private function incident(string $check): ?MonitorIncident
    {
        $this->monitor()->runRound(force: true);

        return MonitorIncident::query()->where('check_key', $check)->whereNull('resolved_at')->first();
    }

    private function statusDirectory(): string
    {
        $status = sys_get_temp_dir().'/bewaking-status-'.bin2hex(random_bytes(4));
        mkdir($status);
        config(['filesystems.update_status' => $status]);
        $this->beforeApplicationDestroyed(static function () use ($status): void {
            array_map('unlink', glob($status.'/*') ?: []);
            rmdir($status);
        });

        return $status;
    }

    public function test_server_files_older_than_the_app_give_a_warning_with_the_fixed_command(): void
    {
        $status = $this->statusDirectory();
        file_put_contents($status.'/status.json', '{"current":"aaaaaaa","opsBehind":true}');
        $incident = $this->incident('serverbestanden');
        $this->assertSame('waarschuwing', $incident?->severity);
        $this->assertStringContainsString('sudo aquatech-servertaken bijwerken', $incident->message);

        // Up to date, or a server that cannot tell: no warning.
        foreach (['false', 'null'] as $behind) {
            file_put_contents($status.'/status.json', '{"current":"aaaaaaa","opsBehind":'.$behind.'}');
            $this->assertNull($this->incident('serverbestanden'), $behind);
        }
    }

    public function test_a_container_restart_since_the_previous_round_is_reported_and_out_of_memory_is_an_error(): void
    {
        // Melding: TAK-0311 (audit T-09): the host writes restart counts into status.json; the app cannot see Docker.
        $status = sys_get_temp_dir().'/bewaking-containers-'.bin2hex(random_bytes(4));
        mkdir($status);
        config(['filesystems.update_status' => $status]);
        $write = static function (array $containers) use ($status): void {
            file_put_contents($status.'/status.json', json_encode(['current' => 'aaaaaaa', 'available' => 'aaaaaaa', 'containers' => $containers]));
        };
        $open = static fn (): ?MonitorIncident => MonitorIncident::query()->where('check_key', 'containers')->whereNull('resolved_at')->first();

        $write([['name' => 'app', 'restarts' => 1, 'oom' => false], ['name' => 'queue', 'restarts' => 0, 'oom' => false]]);
        $this->monitor()->runRound(force: true);
        $this->assertNull($open(), 'the first measurement is only remembered');

        $write([['name' => 'app', 'restarts' => 2, 'oom' => false], ['name' => 'queue', 'restarts' => 0, 'oom' => false]]);
        $this->monitor()->runRound(force: true);
        $incident = $open();
        $this->assertNotNull($incident);
        $this->assertSame('waarschuwing', $incident->severity);
        $this->assertStringContainsString('app (1x)', $incident->message);

        $write([['name' => 'app', 'restarts' => 2, 'oom' => false], ['name' => 'queue', 'restarts' => 3, 'oom' => true]]);
        $this->monitor()->runRound(force: true);
        $incident = $open();
        $this->assertNotNull($incident);
        $this->assertSame('fout', $incident->severity, 'out of memory is an error');
        $this->assertStringContainsString('queue (3x, geheugen vol)', $incident->message);
        $this->assertStringNotContainsString('app (', $incident->message);

        // No new restart, and a recreated container (count back to 0 after an update) is no restart: closed.
        $write([['name' => 'app', 'restarts' => 0, 'oom' => false], ['name' => 'queue', 'restarts' => 3, 'oom' => true]]);
        $this->monitor()->runRound(force: true);
        $this->assertNull($open());

        unlink($status.'/status.json');
        rmdir($status);
    }

    public function test_the_mollie_key_is_checked_at_most_once_an_hour(): void
    {
        $settings = new Settings;
        $settings->set('mollieApiKey', 'test_abcdefghijklmnopqrstuvwxyz0123');
        $settings->set('shopPublicUrl', 'https://shop.example.nl/');
        $monitor = $this->monitor();
        $monitor->runRound(force: true);
        $monitor->runRound(force: true);
        $mollie = array_filter($this->calls, fn (string $call): bool => str_contains($call, 'api.mollie.com'));
        $this->assertCount(1, $mollie);

        $settings->forget('shopPublicUrl');
        $monitor->runRound(force: true);
        $this->assertSame('fout', MonitorIncident::query()->where('check_key', 'mollie')->sole()->severity);
    }

    public function test_error_lines_are_removed_after_the_retention(): void
    {
        (new Settings)->set('logErrorRetentionDays', 10);
        DB::table('failed_jobs')->insert([
            ['uuid' => 'oud', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => CarbonImmutable::now()->subDays(11)],
            ['uuid' => 'nieuw', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => CarbonImmutable::now()->subDays(9)],
        ]);
        $base = ['severity' => 'fout', 'title' => 'T', 'first_at' => CarbonImmutable::now()->subDays(20), 'last_at' => CarbonImmutable::now()->subDays(20)];
        MonitorIncident::query()->create([...$base, 'check_key' => 'oud', 'state' => 'opgelost', 'resolved_at' => CarbonImmutable::now()->subDays(11)]);
        MonitorIncident::query()->create([...$base, 'check_key' => 'recent', 'state' => 'opgelost', 'resolved_at' => CarbonImmutable::now()->subDays(2)]);
        MonitorIncident::query()->create([...$base, 'check_key' => 'open', 'state' => 'open']);

        $this->assertSame(['failed_jobs' => 1, 'incidents' => 1, 'log_lines' => 0], app(ErrorRetention::class)->prune());
        $this->assertSame(['nieuw'], DB::table('failed_jobs')->pluck('uuid')->all());
        $this->assertEqualsCanonicalizing(['recent', 'open'], MonitorIncident::query()->pluck('check_key')->all());
    }

    public function test_the_database_allows_only_one_open_incident_per_check(): void
    {
        $base = ['severity' => 'fout', 'title' => 'T', 'state' => 'open', 'first_at' => CarbonImmutable::now(), 'last_at' => CarbonImmutable::now()];
        MonitorIncident::query()->create([...$base, 'check_key' => 'dubbel']);
        $this->expectException(UniqueConstraintViolationException::class);
        MonitorIncident::query()->create([...$base, 'check_key' => 'dubbel']);
    }

    private function monitor(): Monitor
    {
        return app(Monitor::class)->withUptime(fn (): ?float => null);
    }

    /** A waiting long job is no incident while the long worker is busy; the normal queue keeps its threshold. */
    public function test_a_long_job_may_wait_while_the_worker_for_long_work_is_busy(): void
    {
        $this->stuckJob('long');
        $running = CarbonImmutable::now()->subMinutes(35)->getTimestamp();
        DB::table('jobs')->insert(['queue' => 'long', 'payload' => '{}', 'attempts' => 1, 'reserved_at' => $running, 'available_at' => $running, 'created_at' => $running]);
        $monitor = $this->monitor();
        $monitor->runRound(force: true);
        $this->assertSame(0, MonitorIncident::query()->where('check_key', 'wachtrij')->count(), 'a Drive copy is running');

        // A busy worker for long work says nothing about the normal queue.
        $this->stuckJob();
        $monitor->runRound(force: true);
        $this->assertSame(1, MonitorIncident::query()->where('check_key', 'wachtrij')->where('state', 'open')->count());
        DB::table('jobs')->where('queue', 'default')->delete();
        $monitor->runRound(force: true);
        $this->assertSame(0, MonitorIncident::query()->where('check_key', 'wachtrij')->where('state', 'open')->count());

        // Nothing is running any more (or the worker died with a job in hand): the waiting job is reported.
        DB::table('jobs')->whereNotNull('reserved_at')->update(['reserved_at' => CarbonImmutable::now()->subMinutes(70)->getTimestamp()]);
        $monitor->runRound(force: true);
        $this->assertSame(1, MonitorIncident::query()->where('check_key', 'wachtrij')->where('state', 'open')->count());
    }

    public function test_the_size_of_the_database_is_shown_and_a_large_table_that_grew_by_half_is_a_warning(): void
    {
        $this->assertNull($this->incident('database-grootte'));
        $sizes = Cache::get('monitoring:table-sizes');
        $this->assertIsArray($sizes);
        $message = data_get(collect(app(Monitor::class)->checkStates())->firstWhere('key', 'database-grootte'), 'message');
        $this->assertIsString($message);
        $this->assertStringContainsString('Grootste tabellen: ', $message);

        // A real table of about 64 MB is too slow for a test: a stored wide column fills it in one statement.
        DB::statement('CREATE TABLE proefgroei (inhoud text)');
        DB::statement('ALTER TABLE proefgroei ALTER COLUMN inhoud SET STORAGE EXTERNAL');
        DB::statement("INSERT INTO proefgroei SELECT repeat('x', 1000000) FROM generate_series(1, 56)");
        Cache::forever('monitoring:table-sizes', ['at' => now()->subDays(10)->toIso8601String(), 'tables' => ['proefgroei' => 30 * 1024 * 1024]]);
        $incident = $this->incident('database-grootte');
        $this->assertSame('waarschuwing', $incident?->severity);
        $this->assertStringContainsString('proefgroei van 30 MB naar', (string) $incident->message);

        Cache::forever('monitoring:table-sizes', ['at' => now()->subDays(10)->toIso8601String(), 'tables' => ['proefgroei' => 50 * 1024 * 1024]]);
        $this->assertNull($this->incident('database-grootte'));
    }

    /** A job that has waited 30 minutes: the queue worker is not running. */
    private function stuckJob(string $queue = 'default'): void
    {
        $at = CarbonImmutable::now()->subMinutes(30)->getTimestamp();
        DB::table('jobs')->insert(['queue' => $queue, 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $at, 'created_at' => $at]);
    }

    public function test_the_history_shows_incidents_of_the_same_moment_on_every_page(): void
    {
        foreach (range(1, 5) as $number) {
            $incident = new MonitorIncident;
            $incident->forceFill(['check_key' => 'proef-'.$number, 'title' => 'Proef', 'severity' => 'fout', 'message' => 'x', 'state' => MonitorIncident::RESOLVED, 'first_at' => '2026-12-12 09:00:00+00', 'last_at' => '2026-12-12 09:00:00+00', 'resolved_at' => '2026-12-12 09:00:00+00'])->save();
        }
        $this->actingAs(User::factory()->admin()->create());

        $seen = [];
        $next = null;
        do {
            $page = $this->getJson('/api/admin/monitoring/incidents?limit=2'.($next === null ? '' : '&before='.urlencode($next)))->assertOk();
            $seen = [...$seen, ...array_column((array) $page->json('incidents'), 'key')];
            $next = $page->json('next');
        } while (is_string($next) && count($seen) < 20);

        sort($seen);
        $this->assertSame(['proef-1', 'proef-2', 'proef-3', 'proef-4', 'proef-5'], $seen);
        foreach (['gisteren', '2026-13-45T99:99:99Z_0193a1c2-7d4e-7f00-8a00-000000000001'] as $before) {
            $this->getJson('/api/admin/monitoring/incidents?before='.$before)->assertUnprocessable();
        }
    }
}
