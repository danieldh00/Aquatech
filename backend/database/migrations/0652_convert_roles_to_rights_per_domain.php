<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rights per domain (ADR 0168, Melding: TAK-0338): replaces the flat rights of every staff role by the new keys. On
 * purpose a superset, so nobody loses access; tightening is done per role afterwards. Customer roles keep their keys.
 *
 * The keys are written out here on purpose: a migration must keep working when the catalogue changes later. Rights
 * that a key needs are added by the application (Rights::withNeeds).
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const array MAP = [
        'plannen' => ['plannen.bewerken'],
        'plannen.alle' => ['plannen.alle'],
        'plannen.goedkeuren' => ['plannen.goedkeuren'],
        'offertes' => ['offertes.volledig', 'offertes.versturen'],
        'offertes.alle' => ['offertes.alle'],
        'klanten' => ['klanten.volledig', 'klanten.exporteren'],
        // Volledig: deleting a work order was part of the old right.
        'werkorders' => ['werkorders.volledig'],
        'planning' => ['werkorders.volledig', 'planning.volledig'],
        'uitvoerder' => ['werkorders.volledig', 'werkorders.uitvoerder'],
        'nieuws' => ['nieuws.volledig'],
        'voorraad' => [
            'artikelen.volledig', 'artikelen.prijzen', 'artikelen.importexport', 'voorraad.volledig', 'voorraad.correctie',
            'inkoop.volledig', 'inkoop.versturen', 'gegevens.inkoopprijzen', 'gegevens.marges',
        ],
        'orderpick' => ['magazijn.volledig', 'magazijn.labels', 'verkooporders.inzien', 'voorraad.bewerken'],
        'nacalculatie' => ['werkorders.volledig', 'gegevens.marges', 'gegevens.inkoopprijzen'],
        'facturen' => ['facturen.volledig', 'facturen.crediteren', 'facturen.boekhouding'],
        'pwa' => ['mobiel.app'],
        'pwa.inkoop' => ['mobiel.inkoop'],
        'pwa.ontvangst' => ['mobiel.voorraad'],
        'pwa.artikel' => ['mobiel.artikelen'],
        'pwa.planning' => ['mobiel.planning'],
        'pwa.werkbon' => ['mobiel.werkorders'],
        'pwa.klanten' => ['mobiel.klanten'],
        'pwa.offerte' => ['mobiel.offertes'],
        'pwa.notities' => ['mobiel.app'],
        'pwa.facturen' => ['mobiel.facturen'],
    ];

    /** What the old rights brought along by themselves (the `needs` of the old catalogue). */
    private const array OLD_NEEDS = [
        'plannen.goedkeuren' => ['plannen.alle'], 'plannen.alle' => ['plannen'], 'offertes.alle' => ['offertes'], 'pwa.inkoop' => ['voorraad'],
        'pwa.ontvangst' => ['orderpick'], 'pwa.artikel' => ['voorraad'], 'pwa.planning' => ['werkorders'], 'pwa.werkbon' => ['werkorders'],
        'pwa.klanten' => ['klanten'], 'pwa.offerte' => ['offertes'], 'pwa.facturen' => ['facturen'],
    ];

    /** Every staff role: reading the news and the contact details of customers, as before. */
    private const array EVERYONE = ['nieuws.inzien', 'gegevens.klantcontact'];

    private const array ADMIN = [
        'plannen.volledig', 'plannen.alle', 'plannen.goedkeuren', 'offertes.volledig', 'offertes.alle', 'offertes.versturen', 'klanten.volledig', 'klanten.exporteren',
        'verkooporders.volledig', 'verkooporders.retour', 'verkooporders.terugbetalen', 'werkorders.volledig', 'werkorders.uitvoerder', 'planning.volledig',
        'artikelen.volledig', 'artikelen.prijzen', 'artikelen.importexport', 'voorraad.volledig', 'voorraad.correctie', 'inkoop.volledig', 'inkoop.versturen',
        'magazijn.volledig', 'magazijn.labels', 'facturen.volledig', 'facturen.crediteren', 'facturen.boekhouding', 'rapportages.volledig',
        'webshop.volledig', 'webshop.publiceren', 'nieuws.volledig', 'instellingen.volledig', 'systeem.volledig',
        'gegevens.inkoopprijzen', 'gegevens.marges', 'gegevens.verkoopprijzen', 'gegevens.klantcontact',
        'mobiel.app', 'mobiel.offertes', 'mobiel.klanten', 'mobiel.werkorders', 'mobiel.planning', 'mobiel.artikelen', 'mobiel.voorraad', 'mobiel.inkoop',
        'mobiel.magazijn', 'mobiel.facturen', 'beheer',
    ];

    public function up(): void
    {
        foreach (DB::table('roles')->where('kind', 'medewerker')->get(['id', 'rights']) as $role) {
            $raw = $role->rights;
            $old = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : null;
            if (is_array($old)) {
                DB::table('roles')->where('id', $role->id)->update(['rights' => json_encode(self::convert(array_values(array_filter($old, is_string(...)))), JSON_THROW_ON_ERROR)]);
            }
        }
    }

    /**
     * The old keys cannot be told from the new ones, so this step is not undone; go back with the back-up that the
     * update makes first.
     */
    public function down(): void {}

    /**
     * @param  list<string>  $old
     * @return list<string>
     */
    private static function convert(array $old): array
    {
        if (in_array('beheer', $old, true)) {
            return self::ADMIN;
        }
        for ($todo = $old; $todo !== [];) {
            foreach (self::OLD_NEEDS[array_pop($todo)] ?? [] as $needed) {
                if (! in_array($needed, $old, true)) {
                    $old[] = $needed;
                    $todo[] = $needed;
                }
            }
        }
        $new = self::EVERYONE;
        foreach ($old as $right) {
            array_push($new, ...(self::MAP[$right] ?? []));
        }
        // Everyone except the picker (who worked without prices) saw sales prices.
        if (array_diff($old, ['orderpick', 'pwa', 'pwa.ontvangst', 'pwa.notities', 'nieuws']) !== []) {
            $new[] = 'gegevens.verkoopprijzen';
        }
        // The pick and count screens of the mobile app followed the right Orders picken.
        if (in_array('orderpick', $old, true) && in_array('mobiel.app', $new, true) || in_array('pwa.ontvangst', $old, true)) {
            array_push($new, 'mobiel.magazijn', 'mobiel.voorraad');
        }

        return array_values(array_unique($new));
    }
};
