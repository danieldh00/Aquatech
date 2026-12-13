<?php

namespace Tests\Feature\Domains\Audit;

use App\Domains\Audit\AuditEntry;
use App\Domains\Audit\Retention;
use App\Domains\Settings\AiUsage;
use App\Domains\Settings\Settings;
use App\Support\Tenancy\Tenancy;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Retention of personal data in logs (AVG): IP addresses after ipRetentionDays, audit entries and AI usage after
 * auditRetentionDays, while the audit log stays append-only for everything else.
 */
final class RetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_ips_are_emptied_and_old_entries_removed_after_their_retention(): void
    {
        app(Settings::class)->set('ipRetentionDays', 10);
        app(Settings::class)->set('auditRetentionDays', 60);
        $recent = $this->entry(5);
        $ipExpired = $this->entry(20);
        $removed = $this->entry(61);

        $outcome = app(Retention::class)->apply();

        $this->assertSame(2, $outcome['audit_ips']);
        $this->assertSame(1, $outcome['audit_entries']);
        $this->assertSame('203.0.113.9', AuditEntry::query()->findOrFail($recent)->ip_address);
        $kept = AuditEntry::query()->findOrFail($ipExpired);
        $this->assertNull($kept->ip_address);
        // Only the address goes: the rest of the entry stays as it was.
        $this->assertSame('login', $kept->event);
        $this->assertSame('Browser', $kept->user_agent);
        $this->assertNull(AuditEntry::query()->find($removed));

        // A second run changes nothing.
        $this->assertSame(['audit_ips' => 0, 'audit_entries' => 0, 'session_ips' => 0, 'ai_usage' => 0], app(Retention::class)->apply());
    }

    public function test_the_audit_log_stays_append_only_outside_the_retention_function(): void
    {
        $old = $this->entry(400);

        $this->assertRefused(fn () => DB::table('audit_log')->where('id', $old)->update(['ip_address' => null]));
        $this->assertRefused(fn () => DB::table('audit_log')->where('id', $old)->delete());
        // Even with the flag of the function set, only emptying the address of an entry and deleting an old one pass.
        $this->assertRefused(function () use ($old): void {
            DB::transaction(function () use ($old): void {
                DB::select("select set_config('aquatech.audit_retention', 'on', true)");
                DB::table('audit_log')->where('id', $old)->update(['event' => 'iets anders']);
            });
        });
        $recent = $this->entry(1);
        $this->assertRefused(function () use ($recent): void {
            DB::transaction(function () use ($recent): void {
                DB::select("select set_config('aquatech.audit_retention', 'on', true)");
                DB::table('audit_log')->where('id', $recent)->delete();
            });
        });
        // Another role that sets the flag itself (a stolen runtime session) may not delete an old entry either: the
        // trigger also wants the owner of the retention function.
        $this->assertRefused(function () use ($old): void {
            DB::transaction(function () use ($old): void {
                DB::statement('CREATE ROLE aqt_retention_probe NOLOGIN');
                DB::statement('GRANT SELECT, DELETE ON audit_log TO aqt_retention_probe');
                DB::statement('SET LOCAL ROLE aqt_retention_probe');
                DB::select("select set_config('aquatech.audit_retention', 'on', true)");
                DB::table('audit_log')->where('id', $old)->delete();
            });
        });
        $this->assertSame(2, AuditEntry::query()->count());
    }

    public function test_the_function_refuses_a_retention_below_the_minimum(): void
    {
        $this->entry(40);

        $this->assertRefused(fn () => DB::select('select * from audit_log_apply_retention(?, ?, ?)', [app(Tenancy::class)->id(), 1, 10]));
        $this->assertRefused(fn () => DB::select('select * from audit_log_apply_retention(?, ?, ?)', [app(Tenancy::class)->id(), 0, 365]));
        $this->assertSame(1, AuditEntry::query()->count());
    }

    public function test_session_ips_and_ai_usage_follow_their_retention(): void
    {
        app(Settings::class)->set('ipRetentionDays', 10);
        app(Settings::class)->set('auditRetentionDays', 60);
        DB::table('sessions')->insert([
            ['id' => 'oud', 'user_id' => null, 'ip_address' => '203.0.113.9', 'user_agent' => null, 'payload' => '', 'last_activity' => now()->subDays(11)->getTimestamp()],
            ['id' => 'nieuw', 'user_id' => null, 'ip_address' => '203.0.113.9', 'user_agent' => null, 'payload' => '', 'last_activity' => now()->getTimestamp()],
        ]);
        foreach ([61, 5] as $days) {
            AiUsage::query()->create(['feature' => 'plan', 'model' => 'm', 'input_tokens' => 1, 'output_tokens' => 1, 'cache_read_tokens' => 0, 'cache_write_tokens' => 0, 'cost_usd_micro' => 1, 'cost_eur_micro' => 1, 'created_at' => now()->subDays($days)]);
        }

        $outcome = app(Retention::class)->apply();

        $this->assertSame(1, $outcome['session_ips']);
        $this->assertSame(1, $outcome['ai_usage']);
        $this->assertNull(DB::table('sessions')->where('id', 'oud')->value('ip_address'));
        $this->assertSame('203.0.113.9', DB::table('sessions')->where('id', 'nieuw')->value('ip_address'));
        $this->assertSame(1, AiUsage::query()->count());
    }

    public function test_the_retention_rounds_are_scheduled(): void
    {
        $events = array_map(static fn (Event $event): string => (string) ($event->description ?? $event->command), app(Schedule::class)->events());
        $this->assertContains('bewaartermijnen', $events);
        $joined = implode("\n", $events);
        $this->assertStringContainsString('model:prune', $joined);
        $this->assertStringContainsString('auth:clear-resets invitations', $joined);
    }

    private function entry(int $daysAgo): string
    {
        $entry = AuditEntry::query()->create(['event' => 'login', 'ip_address' => '203.0.113.9', 'user_agent' => 'Browser', 'occurred_at' => now()->subDays($daysAgo)]);

        return $entry->id;
    }

    private function assertRefused(callable $action): void
    {
        try {
            // A savepoint, so the refused statement does not abort the transaction of the test.
            DB::transaction(static fn () => $action());
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('The database allowed it.');
    }
}
