<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The fixed role beheerder gets the new right `pwa.ontvangst` (Mobiele app: ontvangst, Melding: TAK-0036). The role is locked, so an
 * organisation cannot tick it itself; other roles get it through Beheer > Rollen.
 */
return new class extends Migration
{
    public function up(): void
    {
        $roles = DB::table('roles')->where('key', 'beheerder')->where('locked', true)->get(['id', 'rights']);
        foreach ($roles as $role) {
            $raw = $role->rights;
            $rights = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : null;
            if (! is_array($rights) || in_array('pwa.ontvangst', $rights, true)) {
                continue;
            }
            $rights[] = 'pwa.ontvangst';
            DB::table('roles')->where('id', $role->id)->update(['rights' => json_encode(array_values($rights), JSON_THROW_ON_ERROR)]);
        }
    }

    public function down(): void
    {
        $roles = DB::table('roles')->where('key', 'beheerder')->where('locked', true)->get(['id', 'rights']);
        foreach ($roles as $role) {
            $raw = $role->rights;
            $rights = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : null;
            if (! is_array($rights)) {
                continue;
            }
            $kept = array_values(array_filter($rights, static fn (mixed $right): bool => $right !== 'pwa.ontvangst'));
            DB::table('roles')->where('id', $role->id)->update(['rights' => json_encode($kept, JSON_THROW_ON_ERROR)]);
        }
    }
};
