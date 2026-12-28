<?php

namespace Tests\Feature\Domains\Logboek;

use App\Domains\Logboek\AppLog;
use App\Domains\Logboek\AppLogEntry;
use App\Domains\Logboek\Listeners\LogFailedJob;
use App\Domains\Logboek\LogRequests;
use App\Domains\Monitoring\ErrorRetention;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use Mockery\MockInterface;
use PDOException;
use RuntimeException;
use Tests\TestCase;

/** Logboek: writing cleans the text, the list filters, the screen needs `beheer`, old lines are pruned. */
final class LogboekTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_needs_beheer(): void
    {
        $this->getJson('/api/admin/logs')->assertUnauthorized();
        $this->getJson('/api/admin/logs.xlsx')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/admin/logs')->assertForbidden();
        $this->getJson('/api/admin/logs.xlsx')->assertForbidden();
    }

    public function test_a_line_is_cleaned_before_it_is_stored(): void
    {
        app(AppLog::class)->record('error', 'fout', 'Mail naar jan@example.nl op NL91ABNA0417164300 mislukt, password=geheim', 'abcd1234', data: ['token' => 'xyz', 'pad' => '/api/x']);

        $line = AppLogEntry::query()->firstOrFail();
        $this->assertStringNotContainsString('jan@example.nl', $line->message);
        $this->assertStringNotContainsString('NL91', $line->message);
        $this->assertStringNotContainsString('geheim', $line->message);
        $this->assertSame('***', ($line->data ?? [])['token'] ?? null);
        $this->assertSame('/api/x', ($line->data ?? [])['pad'] ?? null);
    }

    public function test_a_request_id_from_the_client_is_only_kept_when_it_is_plain(): void
    {
        $log = app(AppLog::class);
        $log->record('warn', 'traag', 'Traag verzoek', requestId: 'req-1.a_B');
        $log->record('warn', 'traag', 'Traag verzoek', requestId: '=HYPERLINK("http://x")');
        $log->record('warn', 'traag', 'Traag verzoek', requestId: str_repeat('a', 41));

        $this->assertSame(['req-1.a_B'], AppLogEntry::query()->whereNotNull('request_id')->pluck('request_id')->all());
    }

    public function test_a_line_of_another_tenant_stays_out_of_list_and_export(): void
    {
        $other = (string) Str::uuid();
        DB::table('tenants')->insert(['id' => $other, 'name' => 'Andere', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('app_logs')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $other, 'logged_at' => now(), 'level' => 'error', 'source' => 'fout', 'message' => 'Vreemde fout']);
        $this->actingAs(User::factory()->admin()->create());
        app(AppLog::class)->record('error', 'fout', 'Eigen fout');

        $list = $this->getJson('/api/admin/logs')->assertOk();
        $this->assertSame(1, $list->json('total'));
        $this->assertStringNotContainsString('Vreemde fout', (string) $list->getContent());
        $this->assertStringNotContainsString('Vreemde fout', (string) $this->get('/api/admin/logs.xlsx')->assertOk()->getContent());
    }

    public function test_writing_without_a_signed_in_user_does_not_fail(): void
    {
        app(AppLog::class)->record('error', 'taak', 'Taak mislukt');

        $this->assertSame(1, AppLogEntry::query()->where('source', 'taak')->count());
    }

    public function test_a_database_error_leaves_its_values_out_of_the_line(): void
    {
        $error = new QueryException('pgsql', 'insert into customers (name) values (?)', ['Jan Jansen'], new RuntimeException('boom'));

        $text = AppLog::describe($error);

        $this->assertStringNotContainsString('Jan Jansen', $text);
        $this->assertStringNotContainsString('insert into', $text);
        $this->assertStringStartsWith('QueryException: databasefout (SQLSTATE', $text);
        $this->assertSame('RuntimeException: boom', AppLog::describe(new RuntimeException('boom')));
    }

    public function test_the_server_log_gets_a_database_error_without_its_values(): void
    {
        /** @var list<string> $logged */
        $logged = [];
        $objects = [];
        Log::listen(static function (MessageLogged $entry) use (&$logged, &$objects): void {
            $objects[] = $entry->context['exception'] ?? null;
            unset($entry->context['exception']);
            $logged[] = $entry->message.json_encode($entry->context, JSON_THROW_ON_ERROR);
        });
        $query = new QueryException('pgsql', 'insert into customers (name) values (?)', ['Jan Jansen'], new PDOException('Key (email)=(jan@example.nl) already exists'));
        $wrapped = new RuntimeException('Wrapped: '.$query->getMessage(), 0, $query);
        $plain = new RuntimeException('boom');

        foreach ([$query, $wrapped, $plain] as $error) {
            AppLog::reportError($error);
        }

        // Only an error without the database keeps its object (with the message and the full trace).
        $this->assertSame([null, null, $plain], $objects);
        foreach (array_slice($logged, 0, 2) as $text) {
            $this->assertStringContainsString('databasefout', $text);
            $this->assertStringContainsString('LogboekTest.php:', stripslashes($text));
            foreach (['Jan Jansen', 'jan@example.nl', 'insert into'] as $value) {
                $this->assertStringNotContainsString($value, $text);
            }
        }
    }

    public function test_a_failed_job_with_a_database_error_leaves_its_values_out(): void
    {
        /** @var Job&MockInterface $job */
        $job = Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\\Jobs\\SaveCustomer');
        $job->shouldReceive('getQueue')->andReturn('default');
        $error = new QueryException('pgsql', 'insert into customers (name) values (?)', ['Jan Jansen'], new RuntimeException('boom'));

        app(LogFailedJob::class)->handle(new JobFailed('database', $job, $error));

        $line = AppLogEntry::query()->where('source', 'taak')->firstOrFail();
        $this->assertStringContainsString('SaveCustomer mislukt', $line->message);
        $this->assertStringNotContainsString('Jan Jansen', $line->message);
    }

    public function test_it_filters_on_level_source_period_and_code(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $log = app(AppLog::class);
        $log->record('error', 'fout', 'Kapot', 'abcd1234', 'req-1');
        $log->record('warn', 'traag', 'GET /api/x duurde 2000 ms', durationMs: 2000);
        $log->record('info', 'bewaking', 'Controle');

        $this->assertSame(3, $this->getJson('/api/admin/logs')->assertOk()->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/logs?level=warn')->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/logs?source=bewaking')->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/logs?q=abcd1234')->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/logs?q=req-1')->json('total'));
        $this->assertSame(0, $this->getJson('/api/admin/logs?from='.CarbonImmutable::now('Europe/Amsterdam')->addDay()->format('Y-m-d'))->json('total'));
        $this->assertSame(3, $this->getJson('/api/admin/logs?to='.CarbonImmutable::now('Europe/Amsterdam')->format('Y-m-d'))->json('total'));
        $this->getJson('/api/admin/logs?level=nope')->assertUnprocessable();
    }

    public function test_it_exports_to_excel(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(AppLog::class)->record('error', 'fout', 'Kapot');

        $response = $this->get('/api/admin/logs.xlsx')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', (string) $response->getContent());
    }

    public function test_paths_are_normalised(): void
    {
        $this->assertSame('/api/quotes/:id/pdf', LogRequests::normalize('api/quotes/0193a1c2-7d4e-7f00-8a00-000000000001/pdf'));
        $this->assertSame('/api/x/:id', LogRequests::normalize('/api/x/42'));
    }

    public function test_a_slow_request_is_logged(): void
    {
        config(['logboek.slow_request_ms' => 0]);
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/logs')->assertOk();

        $this->assertTrue(AppLogEntry::query()->where('source', 'traag')->exists());
    }

    public function test_old_lines_are_pruned_by_level(): void
    {
        $old = CarbonImmutable::now()->subDays(40);
        AppLogEntry::query()->create(['logged_at' => $old, 'level' => 'warn', 'source' => 'traag', 'message' => 'oud']);
        AppLogEntry::query()->create(['logged_at' => $old, 'level' => 'error', 'source' => 'fout', 'message' => 'oud fout']);
        AppLogEntry::query()->create(['logged_at' => CarbonImmutable::now(), 'level' => 'error', 'source' => 'fout', 'message' => 'nieuw']);

        $result = app(ErrorRetention::class)->prune();

        $this->assertSame(2, $result['log_lines']);
        $this->assertSame(['nieuw'], AppLogEntry::query()->pluck('message')->all());
    }
}
