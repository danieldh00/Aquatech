<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Roles per organisation (ADR 0020). Every role is a row, also the five default roles, which are seeded here.
 * The rights themselves are a fixed catalogue in App\Domains\Team\Rights; a role stores the keys it has.
 */
return new class extends Migration
{
    /**
     * The default roles at the time of this migration. Kept here on purpose: a migration must keep working
     * when the catalogue in the application changes later.
     *
     * @var list<array{key: string, name: string, kind: string, locked: bool, description: string, rights: list<string>}>
     */
    private const array DEFAULT_ROLES = [
        [
            'key' => 'beheerder',
            'name' => 'Beheerder',
            'kind' => 'medewerker',
            'locked' => true,
            'description' => 'Alles binnen de organisatie: gebruikers, rollen, instellingen, historie, alle plannen, offertes en werkorders.',
            'rights' => ['plannen', 'plannen.alle', 'plannen.goedkeuren', 'offertes', 'offertes.alle', 'klanten', 'werkorders', 'planning', 'uitvoerder', 'nieuws', 'voorraad', 'orderpick', 'nacalculatie', 'facturen', 'beheer'],
        ],
        [
            'key' => 'installateur',
            'name' => 'Installateur',
            'kind' => 'medewerker',
            'locked' => false,
            'description' => 'Plannen maken en bewerken, offertes opstellen, werkorders uitvoeren en de voorraad bijhouden; geen gebruikers of instellingen.',
            'rights' => ['plannen', 'plannen.alle', 'plannen.goedkeuren', 'offertes', 'offertes.alle', 'klanten', 'werkorders', 'planning', 'uitvoerder', 'voorraad'],
        ],
        [
            'key' => 'planner',
            'name' => 'Planner',
            'kind' => 'medewerker',
            'locked' => false,
            'description' => 'Werkorders inplannen in de agenda en afspraken met klanten regelen; werkorders en klantdossiers inzien.',
            'rights' => ['werkorders', 'planning'],
        ],
        [
            'key' => 'picker',
            'name' => 'Picker',
            'kind' => 'medewerker',
            'locked' => false,
            'description' => 'Alleen bestellingen picken in de orderpick-app van het magazijn: scannen, aantallen invullen en afmelden.',
            'rights' => ['orderpick'],
        ],
        [
            'key' => 'klant',
            'name' => 'Klant',
            'kind' => 'klant',
            'locked' => false,
            'description' => 'Alleen de eigen plannen en de eigen offertes inzien en accepteren; klantportaal met afspraken en opleverdossier.',
            'rights' => ['plannen', 'offertes.klant', 'portaal'],
        ],
    ];

    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('key', 30);
            $table->string('name', 40);
            $table->text('description')->nullable();
            $table->string('kind', 20);
            $table->jsonb('rights');
            // Locked: rights and name are fixed (the role beheerder), so the organisation can always be managed.
            $table->boolean('locked')->default(false);
            // Default roles cannot be deleted; own roles can, once no user has them.
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'key']);
        });

        DB::statement("alter table roles add constraint roles_kind_check check (kind in ('medewerker', 'klant'))");

        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            foreach (self::DEFAULT_ROLES as $role) {
                DB::table('roles')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'key' => $role['key'],
                    'name' => $role['name'],
                    'description' => $role['description'],
                    'kind' => $role['kind'],
                    'rights' => json_encode($role['rights'], JSON_THROW_ON_ERROR),
                    'locked' => $role['locked'],
                    'is_default' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
