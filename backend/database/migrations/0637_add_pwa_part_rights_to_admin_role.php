<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The fixed role beheerder gets the new rights of the mobile app parts (Melding: TAK-0036): planning, werkbon afmelden,
 * klant opzoeken, snelle offerte, taken en notities and openstaande facturen. The role is locked, so an organisation
 * cannot tick them itself; other roles get them through Beheer > Rollen.
 */
return new class extends Migration
{
    private const array RIGHTS = ['pwa.planning', 'pwa.werkbon', 'pwa.klanten', 'pwa.offerte', 'pwa.notities', 'pwa.facturen'];

    public function up(): void
    {
        $roles = DB::table('roles')->where('key', 'beheerder')->where('locked', true)->get(['id', 'rights']);
        foreach ($roles as $role) {
            $raw = $role->rights;
            $rights = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : null;
            if (! is_array($rights)) {
                continue;
            }
            $missing = array_values(array_filter(self::RIGHTS, static fn (string $right): bool => ! in_array($right, $rights, true)));
            if ($missing === []) {
                continue;
            }
            DB::table('roles')->where('id', $role->id)->update(['rights' => json_encode(array_values([...$rights, ...$missing]), JSON_THROW_ON_ERROR)]);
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
            $kept = array_values(array_filter($rights, static fn (mixed $right): bool => ! in_array($right, self::RIGHTS, true)));
            DB::table('roles')->where('id', $role->id)->update(['rights' => json_encode($kept, JSON_THROW_ON_ERROR)]);
        }
    }
};
