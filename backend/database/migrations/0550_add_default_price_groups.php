<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The default price groups of Prijsafspraken (ADR 0150, Melding: TAK-0043): Basis, Installateur S, Installateur M,
 * Installateur L and Groothandel, all without rules (0%). Only for an organization that has no groups yet.
 */
return new class extends Migration
{
    private const array NAMES = ['Basis', 'Installateur S', 'Installateur M', 'Installateur L', 'Groothandel'];

    public function up(): void
    {
        $now = now();
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            if (DB::table('price_groups')->where('tenant_id', $tenantId)->exists()) {
                continue;
            }
            foreach (self::NAMES as $sort => $name) {
                DB::table('price_groups')->insert([
                    'id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'name' => $name, 'sort' => $sort,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // The groups may have been renamed or given customers; they stay.
    }
};
