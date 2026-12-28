<?php

namespace Tests\Feature\Domains\SystemUpdate;

use App\Domains\Audit\AuditEntry;
use App\Domains\News\ReleaseNote;
use App\Domains\News\ReleaseNotes;
use App\Domains\SystemUpdate\SystemUpdate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Updating from the app (ADR 0147): the host writes status files, the app reads them and writes only request files.
 * The directories are temporary; nothing outside the test is touched.
 */
final class SystemUpdateTest extends TestCase
{
    use RefreshDatabase;

    private string $status;

    private string $request;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-14 10:00:00');
        Cache::flush();
        $base = sys_get_temp_dir().'/system-update-test-'.bin2hex(random_bytes(4));
        $this->status = $base.'/status';
        $this->request = $base.'/request';
        File::ensureDirectoryExists($this->status);
        File::ensureDirectoryExists($this->request);
        config(['filesystems.update_status' => $this->status, 'filesystems.update_request' => $this->request]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->status));
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_everything_needs_beheer(): void
    {
        $this->getJson('/api/admin/system-update')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/admin/system-update')->assertForbidden();
        $this->postJson('/api/admin/system-update', ['version' => 'abcdef1', 'password' => 'x'])->assertForbidden();
        $this->postJson('/api/admin/system-update/check')->assertForbidden();
        $this->deleteJson('/api/admin/system-update/request')->assertForbidden();
        $this->putJson('/api/admin/system-update/auto', ['auto' => false])->assertForbidden();
        $this->putJson('/api/admin/system-update/window', ['enabled' => true, 'start' => '22:00', 'end' => '06:00'])->assertForbidden();
    }

    public function test_the_server_tasks_show_only_on_a_stand_alone_server(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/system-update')->assertOk()->assertJsonPath('host_tasks', null);

        // The WAL archive marks a stand-alone server before its first run of the starter: everything is open.
        file_put_contents($this->status.'/wal.json', '{"archive_mode":"on"}');
        $tasks = $this->getJson('/api/admin/system-update')->assertOk()->json('host_tasks');
        $this->assertIsArray($tasks);
        $this->assertSame(['001-vps-voorbereiden'], array_slice(array_column($tasks, 'id'), 0, 1));
        $this->assertSame(array_fill(0, count($tasks), null), array_column($tasks, 'done_at'));
        // A task in the list without its function in the starter would stop the fixed command on the server.
        $starter = File::get(base_path('../deploy/vps/servertaken.sh'));
        foreach (array_column($tasks, 'id') as $id) {
            $this->assertIsString($id);
            $this->assertStringContainsString("\nvpstask_".str_replace('-', '_', $id).'()', $starter);
        }

        file_put_contents($this->status.'/host-tasks.json', '{"done":{"001-vps-voorbereiden":"2026-12-22T08:00:00Z","999-onbekend":"x"},"checkedAt":"2026-12-22T08:00:00Z"}');
        $this->getJson('/api/admin/system-update')->assertOk()
            ->assertJsonPath('host_tasks.0.done_at', '2026-12-22T08:00:00+00:00')
            ->assertJsonPath('host_tasks.1.done_at', null)
            ->assertJsonCount(count($tasks), 'host_tasks');
    }

    public function test_not_configured_says_so_and_refuses_writes(): void
    {
        config(['filesystems.update_status' => '', 'filesystems.update_request' => '']);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/system-update')->assertOk()->assertJsonPath('configured', false);
        $this->postJson('/api/admin/system-update/check')->assertStatus(501)->assertJsonPath('error', 'not_configured');
        $this->putJson('/api/admin/system-update/auto', ['auto' => false])->assertStatus(501);
    }

    public function test_shows_running_and_available_build(): void
    {
        $this->host(['current' => 'aaaaaaa', 'available' => 'bbbbbbb', 'checkedAt' => '2026-12-14T09:50:00Z', 'channel' => 'master']);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/system-update')->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('running', 'aaaaaaa')
            ->assertJsonPath('available', 'bbbbbbb')
            ->assertJsonPath('newer', true)
            ->assertJsonPath('channel', 'master')
            ->assertJsonPath('auto', true)
            ->assertJsonPath('window.enabled', false)
            ->assertJsonPath('window.open', true)
            ->assertJsonPath('status.state', 'idle')
            ->assertJsonPath('status.checked_at', '2026-12-14T09:50:00+00:00')
            ->assertJsonPath('pending', null);
    }

    public function test_the_downtime_of_the_last_update_is_shown_and_garbage_is_ignored(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->host(['current' => 'aaaaaaa', 'available' => 'aaaaaaa']);
        $this->getJson('/api/admin/system-update')->assertOk()->assertJsonPath('downtime', null);

        file_put_contents($this->status.'/stilstand.json', '{"seconds":23,"at":"2026-12-28T10:00:00Z"}');
        $this->getJson('/api/admin/system-update')->assertOk()->assertJsonPath('downtime', ['seconds' => 23, 'at' => '2026-12-28T10:00:00+00:00']);

        file_put_contents($this->status.'/stilstand.json', '{"seconds":"veel","at":"2026-12-28T10:00:00Z"}');
        $this->getJson('/api/admin/system-update')->assertOk()->assertJsonPath('downtime', null);
    }

    public function test_disk_free_outside_0_to_100_or_not_an_int_is_ignored(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ([150, '19'] as $bad) {
            $this->host(['current' => 'aaaaaaa', 'available' => 'aaaaaaa', 'diskFreePct' => $bad]);
            $this->getJson('/api/admin/system-update')->assertOk()->assertJsonPath('disk_free_pct', null);
        }
        // Free GB: a whole number from 0 up; anything else is ignored (Melding: TAK-0311).
        foreach (['8', -1, 2_000_000] as $bad) {
            $this->host(['current' => 'aaaaaaa', 'available' => 'aaaaaaa', 'diskFreeGb' => $bad]);
            $this->getJson('/api/admin/system-update')->assertOk()->assertJsonPath('disk_free_gb', null);
        }
    }

    public function test_builds_get_the_version_number_of_the_log(): void
    {
        ReleaseNote::query()->forceCreate([
            'version' => '1.77.9', 'ordering' => ReleaseNotes::ordering('1.77.9'), 'released_on' => '2026-12-14', 'title' => 'x', 'items' => [],
        ]);
        $this->host(['current' => 'aaaaaaa', 'available' => 'bbbbbbb']);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/system-update')->assertOk()
            ->assertJsonPath('running_label', '1.77.9 (build aaaaaaa)')
            ->assertJsonPath('available_label', 'bbbbbbb');

        $this->host(['current' => 'aaaaaaa', 'available' => 'aaaaaaa']);
        $this->getJson('/api/admin/system-update')->assertOk()->assertJsonPath('available_label', '1.77.9 (build aaaaaaa)');
    }

    public function test_equal_builds_are_not_newer_and_garbage_is_ignored(): void
    {
        $this->host(['current' => 'aaaaaaa', 'available' => 'aaaaaaa', 'checkError' => "Controle mislukt: x\u{0007}y", 'diskFreePct' => 19, 'diskFreeGb' => 23]);
        file_put_contents($this->status.'/run.json', json_encode(['state' => 'hacked', 'step' => '<script>', 'version' => '../../etc', 'message' => str_repeat('a', 900)]));
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/system-update')->assertOk()
            ->assertJsonPath('newer', false)
            ->assertJsonPath('check_error', 'Controle mislukt: x y')
            ->assertJsonPath('disk_free_pct', 19)
            ->assertJsonPath('disk_free_gb', 23)
            ->assertJsonPath('status.state', 'idle')
            ->assertJsonPath('status.step', null)
            ->assertJsonPath('status.version', null);
    }

    public function test_a_symlinked_or_huge_status_file_counts_as_absent(): void
    {
        symlink('/etc/hostname', $this->status.'/status.json');
        file_put_contents($this->status.'/run.json', str_repeat('x', 70000));
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/system-update')->assertOk()
            ->assertJsonPath('available', null)
            ->assertJsonPath('status.state', 'idle');
    }

    public function test_install_needs_the_own_password_and_the_shown_build(): void
    {
        $this->host(['current' => 'aaaaaaa', 'available' => 'bbbbbbb']);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->postJson('/api/admin/system-update', ['version' => 'bbbbbbb', 'password' => 'fout'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertFileDoesNotExist($this->request.'/request.json');
        $this->assertTrue(AuditEntry::query()->where('event', 'update.wachtwoord_fout')->exists());

        $this->postJson('/api/admin/system-update', ['version' => 'ccccccc', 'password' => $this->password()])
            ->assertStatus(409)->assertJsonPath('error', 'version_changed');
        $this->postJson('/api/admin/system-update', ['version' => '../x', 'password' => $this->password()])->assertUnprocessable();

        $this->postJson('/api/admin/system-update', ['version' => 'bbbbbbb', 'password' => $this->password()])
            ->assertStatus(202)->assertJsonPath('pending.version', 'bbbbbbb')->assertJsonPath('pending.kind', 'installatie');
        /** @var array<string, mixed> $written */
        $written = json_decode((string) file_get_contents($this->request.'/request.json'), true);
        $this->assertSame('bbbbbbb', $written['version']);
        $this->assertSame($admin->id, $written['by']);
        $this->assertTrue(AuditEntry::query()->where('event', 'update.aangevraagd')->exists());

        // A second request while one waits is refused.
        $this->postJson('/api/admin/system-update', ['version' => 'bbbbbbb', 'password' => $this->password()])
            ->assertStatus(409)->assertJsonPath('error', 'pending');
    }

    public function test_install_without_a_newer_build_or_during_a_roll_out_is_refused(): void
    {
        $this->host(['current' => 'aaaaaaa', 'available' => 'aaaaaaa']);
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/system-update', ['version' => 'aaaaaaa', 'password' => $this->password()])
            ->assertStatus(409)->assertJsonPath('error', 'no_update');

        $this->host(['current' => 'aaaaaaa', 'available' => 'bbbbbbb']);
        file_put_contents($this->status.'/run.json', json_encode(['state' => 'bezig', 'step' => 'herstarten', 'startedAt' => '2026-12-14T09:58:00Z']));
        $this->postJson('/api/admin/system-update', ['version' => 'bbbbbbb', 'password' => $this->password()])
            ->assertStatus(409)->assertJsonPath('error', 'busy');
        $this->getJson('/api/admin/system-update')->assertJsonPath('status.state', 'bezig')->assertJsonPath('status.step', 'herstarten');
    }

    public function test_a_roll_out_that_never_finished_counts_as_interrupted(): void
    {
        $this->host(['current' => 'aaaaaaa', 'available' => 'bbbbbbb']);
        file_put_contents($this->status.'/run.json', json_encode(['state' => 'bezig', 'step' => 'herstarten', 'startedAt' => '2026-12-14T08:00:00Z']));
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/system-update')->assertOk()
            ->assertJsonPath('status.state', 'mislukt')
            ->assertJsonPath('status.message', 'De update is onderbroken. Controleer de server.');
        $this->postJson('/api/admin/system-update', ['version' => 'bbbbbbb', 'password' => $this->password()])->assertStatus(202);
    }

    public function test_check_writes_a_check_request_once_and_reuses_a_recent_one(): void
    {
        $this->host(['current' => 'aaaaaaa', 'available' => 'aaaaaaa', 'checkedAt' => '2026-12-14T09:00:00Z']);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/admin/system-update/check')->assertStatus(202)
            ->assertJsonPath('checking', true)->assertJsonPath('pending.kind', 'controle');
        /** @var array<string, mixed> $requested */
        $requested = json_decode((string) file_get_contents($this->request.'/request.json'), true);
        $this->assertTrue($requested['check']);
        $this->assertSame(1, AuditEntry::query()->where('event', 'update.controle')->count());

        // The host picks it up and answers: the check is over.
        unlink($this->request.'/request.json');
        $this->host(['current' => 'aaaaaaa', 'available' => 'bbbbbbb', 'checkedAt' => '2026-12-14T10:00:05Z']);
        $this->getJson('/api/admin/system-update')->assertJsonPath('checking', false)->assertJsonPath('newer', true);

        // Clicking again within ten seconds does not start a second round.
        CarbonImmutable::setTestNow('2026-12-14 10:00:06');
        $this->postJson('/api/admin/system-update/check')->assertStatus(202);
        $this->assertFileDoesNotExist($this->request.'/request.json');
        $this->assertSame(1, AuditEntry::query()->where('event', 'update.controle')->count());
    }

    public function test_cancel_removes_only_an_open_request(): void
    {
        $this->host(['current' => 'aaaaaaa', 'available' => 'bbbbbbb']);
        $this->actingAs(User::factory()->admin()->create());
        $this->deleteJson('/api/admin/system-update/request')->assertNotFound();

        $this->postJson('/api/admin/system-update', ['version' => 'bbbbbbb', 'password' => $this->password()])->assertStatus(202);
        $this->deleteJson('/api/admin/system-update/request')->assertOk()->assertJsonPath('pending', null);
        $this->assertFileDoesNotExist($this->request.'/request.json');
        $this->assertTrue(AuditEntry::query()->where('event', 'update.ingetrokken')->exists());
    }

    public function test_auto_and_window_are_kept_in_policy_json_next_to_each_other(): void
    {
        $this->host(['current' => 'aaaaaaa', 'available' => 'aaaaaaa']);
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson('/api/admin/system-update/auto', ['auto' => false])->assertOk()->assertJsonPath('auto', false);
        $this->putJson('/api/admin/system-update/window', ['enabled' => true, 'start' => '23:00', 'end' => '05:30'])->assertOk()
            ->assertJsonPath('auto', false)
            ->assertJsonPath('window.enabled', true)->assertJsonPath('window.start', '23:00')->assertJsonPath('window.end', '05:30');
        $policy = json_decode((string) file_get_contents($this->request.'/policy.json'), true);
        $this->assertSame(['auto' => false, 'windowEnabled' => true, 'windowStart' => '23:00', 'windowEnd' => '05:30'], $policy);

        $this->putJson('/api/admin/system-update/window', ['enabled' => true, 'start' => '25:00', 'end' => '06:00'])->assertUnprocessable();
        $this->putJson('/api/admin/system-update/auto', ['auto' => 'misschien'])->assertUnprocessable();
        $this->assertTrue(AuditEntry::query()->where('event', 'update.automatisch')->exists());
        $this->assertTrue(AuditEntry::query()->where('event', 'update.uitrolvenster')->exists());
    }

    public function test_window_is_open_or_closed_in_amsterdam_time(): void
    {
        $this->host(['current' => 'aaaaaaa', 'available' => 'aaaaaaa']);
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/system-update/window', ['enabled' => true, 'start' => '22:00', 'end' => '06:00'])->assertOk();

        CarbonImmutable::setTestNow('2026-12-14 10:00:00'); // 11:00 in Amsterdam
        $this->getJson('/api/admin/system-update')->assertJsonPath('window.open', false);
        CarbonImmutable::setTestNow('2026-12-14 22:30:00'); // 23:30 in Amsterdam
        $this->getJson('/api/admin/system-update')->assertJsonPath('window.open', true);
    }

    public function test_in_window_rule(): void
    {
        $this->assertTrue(SystemUpdate::inWindow('22:00', '06:00', '23:00'));
        $this->assertTrue(SystemUpdate::inWindow('22:00', '06:00', '05:59'));
        $this->assertFalse(SystemUpdate::inWindow('22:00', '06:00', '06:00'));
        $this->assertTrue(SystemUpdate::inWindow('08:00', '17:00', '12:00'));
        $this->assertFalse(SystemUpdate::inWindow('08:00', '17:00', '17:00'));
        $this->assertTrue(SystemUpdate::inWindow('10:00', '10:00', '03:00'));
    }

    /**
     * @param  array<string, int|string>  $values
     */
    private function host(array $values): void
    {
        file_put_contents($this->status.'/status.json', json_encode($values));
    }

    private function password(): string
    {
        return 'password';
    }
}
