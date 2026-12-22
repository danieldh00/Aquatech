<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rights that differ per person, purchasing and margins only for Beheerder, and the sales amounts split in two
 * (Melding: TAK-0350, ADR 0171). Every staff role but Beheerder loses the locked rights; Installateur and Picker get the
 * starting values the owner chose. The keys are written out: a migration must keep working when the catalogue changes.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array LOCKED = [
        'inkoop.inzien', 'inkoop.bewerken', 'inkoop.volledig', 'inkoop.versturen', 'mobiel.inkoop', 'artikelen.prijzen',
        'gegevens.inkoopprijzen', 'gegevens.marges', 'gegevens.nacalculatie',
    ];

    /** @var array<string, list<string>> */
    private const array STARTING_VALUES = [
        'installateur' => [
            'plannen.bewerken', 'klanten.inzien', 'werkorders.bewerken', 'werkorders.uitvoerder', 'planning.inzien', 'artikelen.inzien', 'nieuws.inzien',
            'gegevens.artikelprijzen', 'gegevens.klantcontact', 'mobiel.app', 'mobiel.werkorders', 'mobiel.planning', 'mobiel.klanten', 'mobiel.artikelen',
        ],
        'picker' => ['artikelen.inzien', 'magazijn.bewerken', 'magazijn.labels', 'nieuws.inzien', 'gegevens.artikelprijzen', 'mobiel.app', 'mobiel.artikelen', 'mobiel.magazijn'],
    ];

    /** @var array<string, string> */
    private const array DESCRIPTIONS = [
        'installateur' => 'Werkorders uitvoeren en plannen tekenen; planning, klanten en artikelen inzien. Ziet geen projectbedragen, inkoopprijzen of marges.',
        'picker' => 'Bestellingen picken en verzenden, artikelen inzien. Ontvangst boeken kan per persoon aan met Voorraad: bewerken.',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // How this person differs from the role: {"added": [...], "removed": [...]}; null = exactly the role.
            $table->jsonb('right_changes')->nullable();
        });

        foreach (DB::table('roles')->where('kind', 'medewerker')->get(['id', 'key', 'rights', 'is_default']) as $role) {
            $stored = is_string($role->rights) ? json_decode($role->rights, true, 512, JSON_THROW_ON_ERROR) : null;
            if (! is_array($stored) || in_array('beheer', $stored, true)) {
                continue;
            }
            $key = is_string($role->key) ? $role->key : '';
            $start = $role->is_default ? (self::STARTING_VALUES[$key] ?? null) : null;
            $values = ['rights' => json_encode($start ?? self::convert(array_values(array_filter($stored, is_string(...)))), JSON_THROW_ON_ERROR)];
            if ($start !== null) {
                $values['description'] = self::DESCRIPTIONS[$key];
            }
            DB::table('roles')->where('id', $role->id)->update($values);
        }
    }

    /**
     * The one sales-prices right comes back for who has the amounts of jobs. The locked rights a role lost are not known
     * any more: those come back only with the back-up that the update makes first.
     */
    public function down(): void
    {
        foreach (DB::table('roles')->where('kind', 'medewerker')->get(['id', 'rights']) as $role) {
            $stored = is_string($role->rights) ? json_decode($role->rights, true, 512, JSON_THROW_ON_ERROR) : null;
            if (! is_array($stored) || in_array('beheer', $stored, true)) {
                continue;
            }
            $rights = array_values(array_diff(array_filter($stored, is_string(...)), ['gegevens.artikelprijzen', 'gegevens.projectbedragen']));
            if (in_array('gegevens.projectbedragen', $stored, true)) {
                $rights[] = 'gegevens.verkoopprijzen';
            }
            DB::table('roles')->where('id', $role->id)->update(['rights' => json_encode($rights, JSON_THROW_ON_ERROR)]);
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('right_changes');
        });
    }

    /**
     * @param  list<string>  $stored
     * @return list<string>
     */
    private static function convert(array $stored): array
    {
        $new = array_values(array_diff($stored, self::LOCKED, ['gegevens.verkoopprijzen']));
        if (in_array('gegevens.verkoopprijzen', $stored, true)) {
            $new[] = 'gegevens.projectbedragen';
        }
        // The price of a single article was open to whoever saw the article, the planner or the order it is in.
        if (array_any($stored, static fn (string $right): bool => $right === 'gegevens.verkoopprijzen' || preg_match('/^(artikelen|plannen)\\./', $right) === 1)) {
            $new[] = 'gegevens.artikelprijzen';
        }

        return $new;
    }
};
