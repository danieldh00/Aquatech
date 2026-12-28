<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The end date of a Microsoft 365 secret made by the automatic setup before the date was kept (Melding: TAK-0527). That
 * secret always runs twelve months and the audit log has the moment. A secret that was typed later has no known date.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('settings')->select(['tenant_id', 'updated_at'])->where('key', 'mailGraphSecret')->get() as $secret) {
            $made = DB::table('audit_log')->where('tenant_id', $secret->tenant_id)->where('event', 'mail.graph_setup_done')->max('occurred_at');
            if (! is_string($made) || ! is_string($secret->updated_at) || Carbon::parse($secret->updated_at)->greaterThan(Carbon::parse($made)->addMinute())) {
                continue;
            }
            DB::table('settings')->insertOrIgnore([
                'id' => (string) Str::uuid7(), 'tenant_id' => $secret->tenant_id, 'key' => 'mailGraphSecretUntil',
                'value' => json_encode(Carbon::parse($made)->addMonths(12)->setTimezone('Europe/Amsterdam')->toDateString()),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'mailGraphSecretUntil')->delete();
    }
};
