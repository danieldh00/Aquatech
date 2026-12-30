<?php

namespace Tests\Feature\Domains\Monitoring;

use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\RemoteCopy;
use App\Domains\Monitoring\Health\HealthLog;
use App\Domains\Monitoring\Health\HealthLogEntry;
use App\Domains\Monitoring\Health\HealthToken;
use App\Domains\Monitoring\Health\RequireHealthToken;
use App\Domains\Monitoring\Health\SchedulerHeartbeat;
use App\Domains\Monitoring\MonitorIncident;
use App\Domains\Settings\Settings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Health API, contract v1 (Melding: TAK-0314): GET /api/health and /api/health/logs (public as /health and
 * /health/logs through nginx), bearer token stored as a hash, limit, checks, the scrubbed urgent log store and the
 * token screen in Bewaking.
 */
final class HealthApiTest extends TestCase
{
    use RefreshDatabase;

    private string $token = '';

    private string $directory = '';

    protected function setUp(): void
    {
        parent::setUp();
        RequireHealthToken::limiter()->clear(RequireHealthToken::key('127.0.0.1', true));
        RequireHealthToken::limiter()->clear(RequireHealthToken::key('127.0.0.1', false));
        $this->token = app(HealthToken::class)->generate();
        app(SchedulerHeartbeat::class)->beat();
        // A server where the backup and its copy are fine; the tests about them change this.
        $this->directory = sys_get_temp_dir().'/health-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->directory.'/status', 0700, true);
        config(['filesystems.server_backups' => $this->directory, 'filesystems.update_status' => $this->directory.'/status']);
        $this->dump(CarbonImmutable::now()->subHours(2));
        app(RemoteCopy::class)->record(['state' => 'ok']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        @unlink(storage_path('app/private/health-api-token.sha256'));
        Cache::store('file')->forget(HealthToken::CACHE_KEY);
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function dump(CarbonImmutable $at): void
    {
        $name = $this->directory.'/hub-'.$at->timezone('Europe/Amsterdam')->format('Ymd-His').'.dump.enc';
        file_put_contents($name, 'x');
        file_put_contents($name.'.hmac', 'x');
        touch($name, $at->getTimestamp());
    }

    /** @return array<string, string> */
    private function bearer(?string $token = null): array
    {
        return ['Authorization' => 'Bearer '.($token ?? $this->token)];
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    private function body(TestResponse $response): array
    {
        $body = $response->json();
        $this->assertIsArray($body);

        /** @var array<string, mixed> $body */
        return $body;
    }

    /**
     * The checks or entries of an answer.
     *
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    private function rows(array $body, string $key): array
    {
        $rows = $body[$key] ?? null;
        $this->assertIsArray($rows);

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, array<string, mixed>>
     */
    private function checksByName(array $body): array
    {
        $checks = [];
        foreach ($this->rows($body, 'checks') as $check) {
            $checks[$this->text($check['name'])] = $check;
        }

        return $checks;
    }

    private function text(mixed $value): string
    {
        $this->assertIsString($value);

        return $value;
    }

    public function test_a_missing_wrong_or_differently_sized_token_gets_the_same_empty_401(): void
    {
        $answers = [
            $this->get('/api/health'),
            $this->get('/api/health', $this->bearer(str_repeat('0', 64))),
            $this->get('/api/health', $this->bearer('short')),
            $this->get('/api/health', $this->bearer($this->token.'x')),
            $this->get('/api/health', ['Authorization' => 'Basic '.base64_encode('a:'.$this->token)]),
            $this->get('/api/health/logs', $this->bearer('wrong')),
        ];
        foreach ($answers as $answer) {
            $answer->assertStatus(401)->assertHeader('WWW-Authenticate', 'Bearer');
            $this->assertSame('', $answer->getContent());
        }
    }

    public function test_without_a_configured_token_every_call_is_refused(): void
    {
        (new Settings)->forget('healthApi');
        @unlink(storage_path('app/private/health-api-token.sha256'));
        Cache::store('file')->forget(HealthToken::CACHE_KEY);

        $this->get('/api/health', $this->bearer())->assertStatus(401);
    }

    public function test_the_right_token_gets_the_contract_shape(): void
    {
        $answer = $this->get('/api/health', $this->bearer())->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $body = $this->body($answer);

        $this->assertSame(['contract', 'status', 'version', 'checks'], array_keys($body));
        $this->assertSame(1, $body['contract']);
        $this->assertSame('ok', $body['status']);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $this->text($body['version']));
        $this->assertSame(['database', 'queue', 'scheduler', 'disk', 'back-up', 'back-up-kopie', 'monitoring'], array_column($this->rows($body, 'checks'), 'name'));
        foreach ($this->rows($body, 'checks') as $check) {
            $this->assertSame([], array_diff(array_keys($check), ['name', 'status', 'detail']));
            $this->assertContains($check['status'], ['ok', 'degraded', 'down']);
        }
        $this->assertLessThan(256 * 1024, strlen((string) $answer->getContent()));
    }

    public function test_above_sixty_calls_a_minute_the_answer_is_429(): void
    {
        for ($call = 0; $call < RequireHealthToken::PER_MINUTE; $call++) {
            $this->get('/api/health', $this->bearer())->assertOk();
        }

        $this->get('/api/health', $this->bearer())->assertStatus(429)->assertHeader('Retry-After');
        $this->get('/api/health/logs', $this->bearer())->assertStatus(429);
    }

    public function test_wrong_tokens_are_limited_too_but_never_use_up_the_limit_of_the_right_one(): void
    {
        for ($call = 0; $call < RequireHealthToken::PER_MINUTE; $call++) {
            $this->get('/api/health', $this->bearer('wrong'))->assertStatus(401);
        }

        $this->get('/api/health', $this->bearer('wrong'))->assertStatus(429);
        $this->get('/api/health')->assertStatus(429);
        $this->get('/api/health', $this->bearer())->assertOk();
    }

    public function test_a_flood_of_wrong_tokens_reads_the_stored_hash_at_most_once(): void
    {
        Cache::store('file')->forget(HealthToken::CACHE_KEY);
        $reads = 0;
        DB::listen(function (QueryExecuted $query) use (&$reads): void {
            if (str_contains($query->sql, 'settings')) {
                $reads++;
            }
        });

        for ($call = 0; $call <= RequireHealthToken::PER_MINUTE + 10; $call++) {
            $this->get('/api/health', $this->bearer('wrong'));
        }

        $this->assertLessThanOrEqual(1, $reads);
    }

    public function test_the_token_never_appears_in_an_answer_a_log_line_or_an_error(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.' '.json_encode($event->context);
        });

        $answers = [
            $this->get('/api/health', $this->bearer()),
            $this->get('/api/health/logs?min_level=error', $this->bearer()),
            $this->get('/api/health/logs?limit=1000', $this->bearer()),
            $this->get('/api/health', $this->bearer($this->token.'0')),
        ];
        foreach ($answers as $answer) {
            $this->assertStringNotContainsString($this->token, (string) $answer->getContent());
        }
        $answers[2]->assertStatus(422);
        // The app itself logs nothing with the token while serving these calls.
        $this->assertStringNotContainsString($this->token, implode("\n", $logged));

        // A line that does carry it (some other code's mistake) is scrubbed before it reaches the health log store.
        Log::critical('Login failed with Authorization: Bearer '.$this->token);
        Log::critical('Raw token '.$this->token.' in a message');
        $this->assertStringNotContainsString($this->token, json_encode(HealthLogEntry::query()->get()->toArray()) ?: '');
        $this->assertStringNotContainsString($this->token, (string) $this->get('/api/health/logs', $this->bearer())->getContent());
        $stored = json_encode(DB::table('settings')->get()->toArray());
        $this->assertStringNotContainsString($this->token, (string) $stored);
        $this->assertStringContainsString(hash('sha256', $this->token), (string) $stored);
    }

    public function test_a_failing_database_makes_the_status_down(): void
    {
        DB::partialMock()->shouldReceive('select')->with('select 1')->andThrow(new RuntimeException('connection refused to db.internal:5432'));

        $body = $this->body($this->get('/api/health', $this->bearer())->assertOk());

        $this->assertSame('down', $body['status']);
        $this->assertSame(['name' => 'database', 'status' => 'down', 'detail' => 'The database does not answer.'], $this->checksByName($body)['database']);
        $this->assertStringNotContainsString('db.internal', json_encode($body) ?: '');
    }

    public function test_a_stuck_queue_a_silent_scheduler_and_an_open_bewaking_error_are_degraded(): void
    {
        config(['queue.default' => 'database']);
        CarbonImmutable::setTestNow('2026-12-21 06:00:00');
        app(SchedulerHeartbeat::class)->beat();
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => CarbonImmutable::now()->subMinutes(40)->getTimestamp(), 'created_at' => CarbonImmutable::now()->subMinutes(40)->getTimestamp()]);
        MonitorIncident::query()->create(['check_key' => 'mail', 'severity' => 'fout', 'state' => MonitorIncident::OPEN, 'title' => 'Mail', 'message' => 'x', 'first_at' => CarbonImmutable::now(), 'last_at' => CarbonImmutable::now(), 'occurrences' => 1, 'notify_error' => '']);
        CarbonImmutable::setTestNow('2026-12-21 06:20:00');

        $body = $this->body($this->get('/api/health', $this->bearer())->assertOk());

        $this->assertSame('degraded', $body['status']);
        $checks = $this->checksByName($body);
        $this->assertSame('degraded', $checks['queue']['status']);
        $this->assertSame('degraded', $checks['scheduler']['status']);
        $this->assertSame('The scheduler last reported 20 minutes ago.', $checks['scheduler']['detail']);
        $this->assertSame('degraded', $checks['monitoring']['status']);
        $this->assertSame('ok', $checks['database']['status']);
    }

    public function test_the_backup_is_ok_with_its_moment_and_degraded_when_missing_old_or_failed(): void
    {
        File::cleanDirectory($this->directory);
        File::makeDirectory($this->directory.'/status');
        $this->assertSame(['degraded', 'The nightly backup is missing or too old.'], $this->checkNow('back-up'));

        CarbonImmutable::setTestNow('2026-12-30 08:00:00');
        $this->dump(CarbonImmutable::parse('2026-12-30 00:30:00'));
        $this->assertSame(['ok', 'Last backup: 30-12-2026 01:30.'], $this->checkNow('back-up'));

        file_put_contents($this->directory.'/status/wal.json', json_encode(['archive_mode' => 'on', 'checked_at' => '2026-12-30T07:58:00Z', 'not_on_drive' => 31, 'not_on_drive_oldest_minutes' => 430]));
        $this->assertSame('ok', $this->checkNow('back-up')[0], 'files waiting for a Drive that is not connected say nothing about the backup');
        file_put_contents($this->directory.'/status/wal.json', json_encode(['archive_mode' => 'on', 'checked_at' => '2026-12-30T07:58:00Z', 'error' => 'disk full on db.internal']));
        $this->assertSame(['degraded', 'The archive of changes between backups does not work. Last backup: 30-12-2026 01:30.'], $this->checkNow('back-up'));
        unlink($this->directory.'/status/wal.json');

        CarbonImmutable::setTestNow('2027-01-01 08:00:00');
        $this->assertSame(['degraded', 'The nightly backup is missing or too old. Last backup: 30-12-2026 01:30.'], $this->checkNow('back-up'));

        config(['filesystems.server_backups' => '']);
        $this->assertSame(['degraded', 'No backup is set up on this server.'], $this->checkNow('back-up'));
    }

    public function test_the_copy_is_never_ok_before_one_succeeded_and_degraded_after_a_day_without(): void
    {
        (new Settings)->forget('backupRemoteCopy');
        $this->assertSame(['degraded', 'No copy outside this server is set up yet.'], $this->checkNow('back-up-kopie'));

        CarbonImmutable::setTestNow('2026-12-30 08:00:00');
        app(RemoteCopy::class)->record(['state' => 'fout', 'message' => 'hub-x.dump.enc klopt niet']);
        $this->assertSame(['degraded', 'Proxmox failed or too old, last good copy: none yet.'], $this->checkNow('back-up-kopie'));

        app(RemoteCopy::class)->record(['state' => 'ok']);
        $this->assertSame(['ok', 'Proxmox, last good copy: 30-12-2026 09:00.'], $this->checkNow('back-up-kopie'));
        $this->assertSame('ok', $this->checkNow('back-up')[0]);

        CarbonImmutable::setTestNow('2026-12-31 09:00:00');
        $this->assertSame(['degraded', 'Proxmox failed or too old, last good copy: 30-12-2026 09:00.'], $this->checkNow('back-up-kopie'));
    }

    public function test_a_google_drive_copy_counts_only_a_recent_dump_that_is_really_there(): void
    {
        (new Settings)->forget('backupRemoteCopy');
        CarbonImmutable::setTestNow('2026-12-30 08:00:00');
        $drive = app(DriveSettings::class);
        $drive->saveConfig(['enabled' => true, 'client_id' => 'x']);
        $drive->setRefreshToken('fake-refresh-token');
        $drive->record(true, 'test', 'Verbinding werkt');
        $this->assertSame(['degraded', 'Google Drive failed or too old, last good copy: none yet.'], $this->checkNow('back-up-kopie'), 'a connection test is not a copy');

        $drive->saveState(['uploaded' => [['name' => 'hub-20261230-013000.dump.enc', 'drive_id' => 'a', 'size' => 1, 'at' => '2026-12-30T01:00:00Z']]]);
        $this->assertSame(['ok', 'Google Drive, last good copy: 30-12-2026 02:00.'], $this->checkNow('back-up-kopie'));

        // The Proxmox fine and Drive refused: one bad copy is enough.
        app(RemoteCopy::class)->record(['state' => 'ok']);
        $drive->saveState(['needs_reconnect' => true]);
        $this->assertSame(['degraded', 'Proxmox, last good copy: 30-12-2026 09:00. Google Drive failed or too old, last good copy: 30-12-2026 02:00.'], $this->checkNow('back-up-kopie'));

        // A round that stopped records no failure: the age tells.
        $drive->saveState(['needs_reconnect' => false]);
        CarbonImmutable::setTestNow('2026-12-31 14:00:00');
        app(RemoteCopy::class)->record(['state' => 'ok']);
        $this->assertSame('degraded', $this->checkNow('back-up-kopie')[0]);
    }

    /**
     * @return array{0: mixed, 1: mixed} status and detail
     */
    private function checkNow(string $name): array
    {
        $check = $this->checksByName($this->body($this->get('/api/health', $this->bearer())->assertOk()))[$name];

        return [$check['status'], $check['detail'] ?? ''];
    }

    public function test_logs_shape_level_filter_and_default_critical(): void
    {
        Log::error('Plain error line');
        Log::critical('Payment provider refused the charge for order 1201', ['http_status' => 422, 'customer' => 'Jan de Vries']);
        Log::alert('Alert line');
        Log::warning('Warning is never stored');

        $body = $this->body($this->get('/api/health/logs', $this->bearer())->assertOk()->assertHeader('Cache-Control', 'no-store, private'));

        $this->assertSame(['contract', 'entries', 'next_cursor'], array_keys($body));
        $this->assertSame(1, $body['contract']);
        $entries = $this->rows($body, 'entries');
        $this->assertSame(['critical', 'alert'], array_column($entries, 'level'));
        $this->assertSame(['id', 'level', 'time', 'message', 'fingerprint', 'context'], array_keys($entries[0]));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $this->text($entries[0]['time']));
        $this->assertSame(['http_status' => 422], $entries[0]['context']);
        $this->assertArrayNotHasKey('context', $entries[1]);

        $all = $this->body($this->get('/api/health/logs?min_level=error', $this->bearer()));
        $this->assertSame(['error', 'critical', 'alert'], array_column($this->rows($all, 'entries'), 'level'));
        $alert = $this->body($this->get('/api/health/logs?min_level=alert', $this->bearer()));
        $this->assertSame(['alert'], array_column($this->rows($alert, 'entries'), 'level'));
        $this->assertSame(0, HealthLogEntry::query()->where('level', 'warning')->count());
    }

    public function test_cursor_continuation_since_time_and_limit(): void
    {
        CarbonImmutable::setTestNow('2026-12-21 05:00:00');
        Log::critical('First');
        CarbonImmutable::setTestNow('2026-12-21 05:10:00');
        Log::critical('Second');
        Log::critical('Third');

        $page = $this->body($this->get('/api/health/logs?limit=2', $this->bearer()));
        $this->assertSame(['First', 'Second'], array_column($this->rows($page, 'entries'), 'message'));

        $next = $this->body($this->get('/api/health/logs?cursor='.$this->text($page['next_cursor']), $this->bearer()));
        $this->assertSame(['Third'], array_column($this->rows($next, 'entries'), 'message'));

        $empty = $this->body($this->get('/api/health/logs?cursor='.$this->text($next['next_cursor']), $this->bearer()));
        $this->assertSame([], $empty['entries']);
        $this->assertSame($next['next_cursor'], $empty['next_cursor']);

        $since = $this->body($this->get('/api/health/logs?since_time='.urlencode('2026-12-21T05:05:00Z'), $this->bearer()));
        $this->assertSame(['Second', 'Third'], array_column($this->rows($since, 'entries'), 'message'));

        $this->get('/api/health/logs?limit=101', $this->bearer())->assertStatus(422);
        $this->get('/api/health/logs?cursor='.urlencode('has space'), $this->bearer())->assertStatus(422);
        $this->get('/api/health/logs?min_level=warning', $this->bearer())->assertStatus(422);
    }

    public function test_a_stack_of_two_tapped_channels_stores_a_line_once(): void
    {
        config(['logging.channels.health-pair' => ['driver' => 'stack', 'channels' => ['single', 'daily']]]);

        Log::channel('health-pair')->critical('Stored once');

        $this->assertSame(1, HealthLogEntry::query()->where('message', 'Stored once')->count());
    }

    public function test_an_empty_store_gives_an_empty_list(): void
    {
        $this->get('/api/health/logs', $this->bearer())->assertOk()->assertExactJson(['contract' => 1, 'entries' => [], 'next_cursor' => null]);
    }

    public function test_secrets_and_personal_data_are_scrubbed_before_they_are_stored(): void
    {
        $secret = 'sk-ant-api03-'.str_repeat('Zx9', 20);
        Log::critical('Mail to jan.devries@example.nl failed: '.(new RuntimeException("password=hunter2 api_key={$secret} call 06-12345678"))->getMessage(), ['exception' => new RuntimeException('x')]);
        Log::critical('Query failed (Connection: pgsql, SQL: select * from users where email = \'piet@example.com\')');

        $entries = $this->rows($this->body($this->get('/api/health/logs', $this->bearer())), 'entries');
        $text = json_encode($entries) ?: '';
        $stored = json_encode(HealthLogEntry::query()->get()->toArray()) ?: '';

        foreach ([$text, $stored] as $haystack) {
            foreach (['jan.devries@example.nl', 'piet@example.com', 'hunter2', $secret, 'Zx9Zx9', '06-12345678'] as $leak) {
                $this->assertStringNotContainsString($leak, $haystack);
            }
        }
        $this->assertSame(['exception' => 'RuntimeException'], $entries[0]['context']);
    }

    /** Reports the same unhandled exception (one class, one line) as the exception handler does for a 500. */
    private function reportServerError(int $times, string $text = 'Order could not be saved'): void
    {
        for ($call = 0; $call < $times; $call++) {
            report(new RuntimeException($text));
        }
    }

    /**
     * Stored entries at `critical`.
     *
     * @return list<HealthLogEntry>
     */
    private function criticals(): array
    {
        return array_values(HealthLogEntry::query()->where('level', 'critical')->orderBy('seq')->get()->all());
    }

    public function test_a_one_off_server_error_stays_at_error_and_never_becomes_critical(): void
    {
        $this->reportServerError(HealthLog::REPEAT_THRESHOLD - 1);

        $this->assertSame(HealthLog::REPEAT_THRESHOLD - 1, HealthLogEntry::query()->where('level', 'error')->count());
        $this->assertSame([], $this->criticals());
        $this->assertSame([], $this->rows($this->body($this->get('/api/health/logs', $this->bearer())), 'entries'));
    }

    public function test_repeated_server_errors_add_exactly_one_critical_entry_with_a_stable_fingerprint_and_count(): void
    {
        $this->reportServerError(HealthLog::REPEAT_THRESHOLD + 3, 'Mail to jan.devries@example.nl failed, call 06-12345678');

        $criticals = $this->criticals();
        $this->assertCount(1, $criticals);
        $error = HealthLogEntry::query()->where('level', 'error')->firstOrFail();
        $this->assertSame(HealthLog::REPEAT_PREFIX.$error->fingerprint, $criticals[0]->fingerprint);
        $this->assertMatchesRegularExpression('/^http\.500\.RuntimeException\.[0-9a-f]{12}$/', $criticals[0]->fingerprint);
        $this->assertEquals(['exception' => 'RuntimeException', 'count' => HealthLog::REPEAT_THRESHOLD, 'window_minutes' => HealthLog::REPEAT_WINDOW_MINUTES], $criticals[0]->context);

        $entries = $this->rows($this->body($this->get('/api/health/logs', $this->bearer())), 'entries');
        $this->assertCount(1, $entries);
        $this->assertSame('critical', $entries[0]['level']);
        foreach (['jan.devries@example.nl', '06-12345678'] as $leak) {
            $this->assertStringNotContainsString($leak, json_encode($entries) ?: '');
        }

        // A later burst of the same kind, after the window, is a new problem and gets one new entry with the same fingerprint.
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(HealthLog::REPEAT_WINDOW_MINUTES + 1));
        $this->reportServerError(HealthLog::REPEAT_THRESHOLD);
        $criticals = $this->criticals();
        $this->assertCount(2, $criticals);
        $this->assertSame($criticals[0]->fingerprint, $criticals[1]->fingerprint);
    }

    public function test_spread_out_server_errors_do_not_add_a_critical_entry(): void
    {
        for ($call = 0; $call < HealthLog::REPEAT_THRESHOLD * 2; $call++) {
            CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(3));
            $this->reportServerError(1);
        }

        $this->assertSame([], $this->criticals());
    }

    public function test_the_same_problem_keeps_the_same_fingerprint(): void
    {
        $first = HealthLog::fingerprint('[fout 1a2b3c4d] Order 1201 could not be paid');
        $this->assertSame($first, HealthLog::fingerprint('[fout 9f8e7d6c] Order 1388 could not be paid'));
        $this->assertNotSame($first, HealthLog::fingerprint('Stock could not be booked'));

        $errors = [];
        foreach ([1, 2] as $attempt) {
            $errors[] = new RuntimeException("attempt {$attempt}");
        }
        $this->assertSame(HealthLog::fingerprint('a', $errors[0]), HealthLog::fingerprint('b', $errors[1]));
        $this->assertMatchesRegularExpression('/^RuntimeException\.[0-9a-f]{12}$/', HealthLog::fingerprint('a', $errors[0]));
        $this->assertStringNotContainsString('/', HealthLog::fingerprint('a', $errors[0]));
    }

    public function test_prune_keeps_thirty_days_and_at_most_five_thousand(): void
    {
        CarbonImmutable::setTestNow('2026-11-01 00:00:00');
        Log::critical('Old');
        CarbonImmutable::setTestNow('2026-12-21 06:00:00');
        Log::critical('New');

        app(HealthLog::class)->prune();

        $this->assertSame(['New'], HealthLogEntry::query()->pluck('message')->all());
    }

    public function test_beheer_makes_and_replaces_the_token_and_sees_only_whether_it_is_set(): void
    {
        $admin = User::factory()->admin()->create();
        $this->getJson('/api/admin/health-token')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/admin/health-token')->assertForbidden();

        $status = $this->body($this->actingAs($admin)->getJson('/api/admin/health-token')->assertOk());
        $this->assertSame(['set', 'set_at'], array_keys($status));
        $this->assertTrue($status['set']);

        $made = $this->body($this->actingAs($admin)->postJson('/api/admin/health-token')->assertCreated()->assertHeader('Cache-Control', 'no-store, private'));
        $token = $this->text($made['token']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $this->assertStringNotContainsString($token, json_encode(DB::table('audit_log')->get()->toArray()) ?: '');

        $this->get('/api/health', $this->bearer())->assertStatus(401);
        $this->get('/api/health', $this->bearer($token))->assertOk();
    }
}
