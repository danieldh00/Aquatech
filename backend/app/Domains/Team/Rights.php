<?php

namespace App\Domains\Team;

/**
 * The catalogue of rights (ADR 0020): the single source in the backend. Keys are those of the old application,
 * so the import can copy roles one to one. A role (table `roles`) stores which of these keys it has.
 *
 * - kinds:  for which kind of role the right can be chosen (medewerker, klant)
 * - locked: cannot be switched on or off; only the fixed role beheerder has it
 * - needs:  only works together with these rights, which are added automatically
 */
final class Rights
{
    public const string KIND_STAFF = 'medewerker';

    public const string KIND_CUSTOMER = 'klant';

    /** @var array<string, string> */
    public const array KINDS = [self::KIND_STAFF => 'Medewerker', self::KIND_CUSTOMER => 'Klant'];

    /** The right that gives access to user, role and settings management; 2FA is mandatory with it (ADR 0013). */
    public const string MANAGE = 'beheer';

    /** @var array<string, array{label: string, description: string, kinds: list<string>, locked: bool, needs: list<string>}> */
    private const array CATALOGUE = [
        'plannen' => ['label' => 'Beregeningsplanner', 'description' => 'Plannen tekenen en de eigen plannen inzien.', 'kinds' => ['medewerker', 'klant'], 'locked' => false, 'needs' => []],
        'plannen.alle' => ['label' => 'Alle plannen', 'description' => 'De plannen van de hele organisatie inzien en bewerken.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['plannen']],
        'plannen.goedkeuren' => ['label' => 'Plannen goedkeuren', 'description' => 'Plannen controleren en goedkeuren; een plan van een klant is pas definitief na goedkeuring.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['plannen.alle']],
        'offertes' => ['label' => 'Offertes opstellen', 'description' => 'Offertes maken, bewerken en naar de klant sturen.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => []],
        'offertes.alle' => ['label' => 'Alle offertes', 'description' => 'De offertes van de hele organisatie, niet alleen de eigen.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['offertes']],
        'klanten' => ['label' => 'Klanten', 'description' => 'De klantenlijst: klanten zoeken, aanmaken, hun gegevens wijzigen en hun offertes, werkorders en facturen zien.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => []],
        'werkorders' => ['label' => 'Werkorders en klantdossiers', 'description' => 'Werkorders inzien en bijwerken, foto\'s toevoegen, klantdossiers bekijken en het blok Vandaag.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => []],
        'planning' => ['label' => 'Planning', 'description' => 'Werkorders inplannen in de agenda en de afspraaklink naar de klant sturen.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['werkorders']],
        'uitvoerder' => ['label' => 'Uitvoerder', 'description' => 'Kan als uitvoerder aan een werkorder worden toegewezen en staat als kolom in de planning.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['werkorders']],
        'nieuws' => ['label' => 'Nieuwsberichten plaatsen', 'description' => 'Berichten plaatsen op de pagina Nieuws voor de collega\'s (of ook voor klanten), eventueel ook per e-mail.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => []],
        'voorraad' => ['label' => 'Artikelen', 'description' => 'De voorraad beheren: artikelen, ontvangsten, tellingen, correcties en wat er op werkorders gereserveerd en afgeboekt is.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => []],
        'orderpick' => ['label' => 'Orders picken', 'description' => 'Webshopbestellingen picken in de orderpick-app: regels scannen, aantallen invullen en de bestelling als gepickt afmelden. Geen prijzen, klantgegevens of instellingen.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => []],
        'nacalculatie' => ['label' => 'Nacalculatie', 'description' => 'Per werkorder de begroting uit de offerte naast de geboekte uren, het materiaalverbruik en de facturen zien, met kosten en marge.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['werkorders']],
        'facturen' => ['label' => 'Facturen', 'description' => 'Facturen maken vanuit werkorders of als losse verkoop, crediteren, betalingen bijhouden en exporteren naar de boekhouding.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => []],
        'pwa' => ['label' => 'Mobiele app', 'description' => 'De mobiele app op de telefoon (adres /pwa) installeren en gebruiken: startscherm met zoeken, snelknoppen en hetzelfde menu als op de pc. Wat de schermen erachter tonen, volgt de andere rechten.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => []],
        'pwa.inkoop' => ['label' => 'Mobiele app: inkoop', 'description' => 'In de mobiele app inkooporders openen, statusknoppen (Bevestigd, Gereed, Verzonden) gebruiken en datums van de leverancier vastleggen.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['pwa', 'voorraad']],
        'pwa.ontvangst' => ['label' => 'Mobiele app: ontvangst', 'description' => 'Het scherm Ontvangst in de mobiele app (snelknop Scannen): barcode scannen met de camera, aantallen per regel, foto\'s van pakbon, CMR en schade. Het ontvangen zelf volgt het recht Orders picken.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['pwa', 'orderpick']],
        'pwa.artikel' => ['label' => 'Mobiele app: artikel', 'description' => 'Het artikelscherm in de mobiele app: voorraad, onderweg, prijzen, leverancier en locatie met snelknoppen voor tellen, bestellen, foto en webshop. Wat het toont volgt het recht Artikelen.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['pwa', 'voorraad']],
        'pwa.planning' => ['label' => 'Mobiele app: planning', 'description' => 'De planning in de mobiele app bekijken per dag en per week. Verschuiven en inplannen kan alleen wie ook het recht Planning heeft.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['pwa', 'werkorders']],
        'pwa.werkbon' => ['label' => 'Mobiele app: werkbon afmelden', 'description' => 'In de mobiele app een werkorder afmelden: uren, materiaal, foto\'s en de handtekening van de klant.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['pwa', 'werkorders']],
        'pwa.klanten' => ['label' => 'Mobiele app: klant opzoeken', 'description' => 'In de mobiele app een klant opzoeken en bellen, mailen of naar het adres navigeren.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['pwa', 'klanten']],
        'pwa.offerte' => ['label' => 'Mobiele app: snelle offerte', 'description' => 'In de mobiele app een conceptofferte maken voor een klant, met artikelen en uren. Afmaken en versturen gaat op de pc.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['pwa', 'offertes']],
        'pwa.notities' => ['label' => 'Mobiele app: taken en notities', 'description' => 'In de mobiele app eigen taken en notities vastleggen, met spraak of een foto, en afvinken.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['pwa']],
        'pwa.facturen' => ['label' => 'Mobiele app: openstaande facturen', 'description' => 'In de mobiele app de openstaande facturen zien, met bedrag, vervaldatum en de klant.', 'kinds' => ['medewerker'], 'locked' => false, 'needs' => ['pwa', 'facturen']],
        'offertes.klant' => ['label' => 'Eigen offertes (klant)', 'description' => 'De offertes die voor dit account klaarstaan inzien en accorderen of afwijzen.', 'kinds' => ['klant'], 'locked' => false, 'needs' => []],
        'portaal' => ['label' => 'Klantportaal', 'description' => 'Mijn portaal: offertes, afspraken, voortgang en het opleverdossier.', 'kinds' => ['klant'], 'locked' => false, 'needs' => []],
        'beheer' => ['label' => 'Beheer', 'description' => 'Gebruikers, rollen, instellingen en historie van de organisatie.', 'kinds' => [], 'locked' => true, 'needs' => []],
    ];

    /**
     * The whole catalogue, in display order.
     *
     * @return array<string, array{label: string, description: string, kinds: list<string>, locked: bool, needs: list<string>}>
     */
    public static function all(): array
    {
        return self::CATALOGUE;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::CATALOGUE);
    }

    public static function exists(string $right): bool
    {
        return isset(self::CATALOGUE[$right]);
    }

    public static function isLocked(string $right): bool
    {
        return self::CATALOGUE[$right]['locked'] ?? false;
    }

    public static function label(string $right): string
    {
        return self::CATALOGUE[$right]['label'] ?? $right;
    }

    /**
     * The rights a role of this kind may be given (without the locked ones).
     *
     * @return list<string>
     */
    public static function forKind(string $kind): array
    {
        $rights = [];
        foreach (self::CATALOGUE as $key => $info) {
            if (! $info['locked'] && in_array($kind, $info['kinds'], true)) {
                $rights[] = $key;
            }
        }

        return $rights;
    }

    /**
     * The given rights plus everything they need, in catalogue order. Unknown keys are dropped.
     * Follows the whole chain: plannen.goedkeuren brings plannen.alle, which brings plannen.
     *
     * @param  array<array-key, mixed>  $rights
     * @return list<string>
     */
    public static function withNeeds(array $rights): array
    {
        $set = [];
        $todo = array_values(array_filter($rights, is_string(...)));
        while ($todo !== []) {
            $right = array_pop($todo);
            if (isset($set[$right]) || ! isset(self::CATALOGUE[$right])) {
                continue;
            }
            $set[$right] = true;
            foreach (self::CATALOGUE[$right]['needs'] as $needed) {
                $todo[] = $needed;
            }
        }

        return array_values(array_filter(self::keys(), static fn (string $key): bool => isset($set[$key])));
    }
}
