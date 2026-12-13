<?php

namespace App\Domains\Audit;

use App\Domains\Settings\AiUsageRecorder;
use App\Domains\Settings\Settings;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Retention of personal data in logs (AVG), as the hourly upkeep of the old app did (`store.applyRetention`,
 * `aiUsage.prune`):
 * - IP addresses in the audit log and in the sign-in sessions after `ipRetentionDays`;
 * - audit log entries and AI usage lines after `auditRetentionDays`.
 * The audit log stays append-only: only the database function audit_log_apply_retention may do this (migration 0007).
 * The Visma log and Logboek lines have their own retention elsewhere.
 */
final class Retention
{
    public function __construct(private readonly Settings $settings, private readonly Tenancy $tenancy, private readonly AiUsageRecorder $aiUsage) {}

    /**
     * @return array{audit_ips: int, audit_entries: int, session_ips: int, ai_usage: int}
     */
    public function apply(): array
    {
        $ipDays = $this->settings->int('ipRetentionDays');
        $keepDays = $this->settings->int('auditRetentionDays');
        $now = CarbonImmutable::now();

        $audit = DB::selectOne('select ips_cleared, entries_removed from audit_log_apply_retention(?, ?, ?)', [$this->tenancy->id(), $ipDays, $keepDays]);
        $auditIps = is_object($audit) && is_numeric($audit->ips_cleared ?? null) ? (int) $audit->ips_cleared : 0;
        $auditEntries = is_object($audit) && is_numeric($audit->entries_removed ?? null) ? (int) $audit->entries_removed : 0;

        return [
            'audit_ips' => $auditIps,
            'audit_entries' => $auditEntries,
            // Framework table without a tenant column: there is one organisation (ADR 0011).
            'session_ips' => DB::table('sessions')->whereNotNull('ip_address')->where('last_activity', '<', $now->subDays($ipDays)->getTimestamp())->update(['ip_address' => null]),
            'ai_usage' => $this->aiUsage->prune(),
        ];
    }
}
