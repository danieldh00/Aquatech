<?php

namespace App\Domains\Team;

/**
 * The catalogue of rights (ADR 0020 and 0168): the single source in the backend. A role (table `roles`) stores which
 * of these keys it has.
 *
 * Staff rights are per domain:
 * - `<domain>.inzien`, `<domain>.bewerken`, `<domain>.volledig`: the level; a higher level needs the lower one
 * - `<domain>.<action>`: an extra action, available from the level Bewerken
 * - `mobiel.app` and `mobiel.<domain>`: the mobile app and which domains it shows
 * - `gegevens.<group>`: sensitive data; without it the server leaves the fields out (SensitiveData)
 * - `beheer`: users and roles, only for the fixed role beheerder
 * Customer roles keep a small list of their own.
 *
 * - kinds:  for which kind of role the right can be chosen (medewerker, klant)
 * - locked: cannot be switched on or off; only the fixed role beheerder has it
 * - needs:  only works together with these rights, which are added automatically
 *
 * @phpstan-type Right array{label: string, description: string, kinds: list<string>, locked: bool, needs: list<string>, type: string, domain: string|null}
 */
final class Rights
{
    public const string KIND_STAFF = 'medewerker';

    public const string KIND_CUSTOMER = 'klant';

    /** @var array<string, string> */
    public const array KINDS = [self::KIND_STAFF => 'Medewerker', self::KIND_CUSTOMER => 'Klant'];

    /** The right that gives access to users and roles; 2FA is mandatory with it (ADR 0013). */
    public const string MANAGE = 'beheer';

    public const string VIEW = 'inzien';

    public const string EDIT = 'bewerken';

    public const string FULL = 'volledig';

    /** @var array<string, string> The levels, from low to high. */
    public const array LEVELS = [self::VIEW => 'Inzien', self::EDIT => 'Bewerken', self::FULL => 'Volledig'];

    /** The right to use the mobile app at all (start screen, own tasks and notes). */
    public const string MOBILE = 'mobiel.app';

    /** @var array<string, string> */
    public const array GROUPS = [
        'verkoop' => 'Verkoop',
        'uitvoering' => 'Uitvoering',
        'logistiek' => 'Logistiek',
        'financieel' => 'Financieel',
        'webshop' => 'Webshop & communicatie',
        'beheer' => 'Beheer',
    ];

    /**
     * The domains in display order. `actions` are the extra actions (key, label, description), `mobile` says whether
     * the mobile app has a screen for the domain.
     *
     * @var array<string, array{group: string, label: string, description: string, mobile: bool, actions: array<string, array{string, string}>}>
     */
    public const array DOMAINS = [
        'plannen' => ['group' => 'verkoop', 'label' => 'Beregeningsplanner', 'description' => 'Plannen tekenen en inzien.', 'mobile' => false, 'actions' => [
            'alle' => ['Alle plannen', 'De plannen van de hele organisatie, niet alleen de eigen.'],
            'goedkeuren' => ['Goedkeuren', 'Plannen controleren en goedkeuren; een plan van een klant is pas definitief na goedkeuring.'],
        ]],
        'offertes' => ['group' => 'verkoop', 'label' => 'Offertes', 'description' => 'Offertes en opvolging.', 'mobile' => true, 'actions' => [
            'alle' => ['Alle offertes', 'De offertes van de hele organisatie, niet alleen de eigen.'],
            'versturen' => ['Versturen', 'Offertes naar de klant sturen.'],
        ]],
        'klanten' => ['group' => 'verkoop', 'label' => 'Klanten', 'description' => 'Klantenlijst, klantkaart en dossiers.', 'mobile' => true, 'actions' => [
            'exporteren' => ['Exporteren', 'De klantenlijst exporteren naar Excel.'],
        ]],
        'verkooporders' => ['group' => 'verkoop', 'label' => 'Verkooporders', 'description' => 'Webshop- en verkooporders en retouren.', 'mobile' => false, 'actions' => [
            'retour' => ['Retour afhandelen', 'Retouren beoordelen en afhandelen.'],
            'terugbetalen' => ['Terugbetalen', 'Geld terugbetalen aan de klant.'],
        ]],
        'werkorders' => ['group' => 'uitvoering', 'label' => 'Werkorders', 'description' => 'Werkorders, uren, materiaal en foto\'s.', 'mobile' => true, 'actions' => [
            'uitvoerder' => ['Kan uitvoerder zijn', 'Kan aan een werkorder worden toegewezen en staat als kolom in de planning.'],
        ]],
        'planning' => ['group' => 'uitvoering', 'label' => 'Planning', 'description' => 'Agenda en afspraaklink.', 'mobile' => true, 'actions' => []],
        'artikelen' => ['group' => 'logistiek', 'label' => 'Artikelen', 'description' => 'Artikelkaart, categorieën, specificaties en media.', 'mobile' => true, 'actions' => [
            'prijzen' => ['Prijzen wijzigen', 'Kostprijs, prijsfactor en verkoopprijs aanpassen.'],
            'importexport' => ['Import/export', 'Artikelen importeren en exporteren.'],
        ]],
        'voorraad' => ['group' => 'logistiek', 'label' => 'Voorraad', 'description' => 'Ontvangst, tellen, boeken en locaties.', 'mobile' => true, 'actions' => [
            'correctie' => ['Correctie boeken', 'De voorraad buiten een telling of ontvangst om corrigeren.'],
        ]],
        'inkoop' => ['group' => 'logistiek', 'label' => 'Inkoop', 'description' => 'Leveranciers, inkooporders, prijslijsten en vracht.', 'mobile' => true, 'actions' => [
            'versturen' => ['Bestelling versturen', 'Inkooporders naar de leverancier sturen.'],
        ]],
        'magazijn' => ['group' => 'logistiek', 'label' => 'Magazijn', 'description' => 'Orderpick, verzenden, labels en pakbon.', 'mobile' => true, 'actions' => [
            'labels' => ['Labels printen', 'Verzendlabels en etiketten printen.'],
        ]],
        'facturen' => ['group' => 'financieel', 'label' => 'Facturen', 'description' => 'Facturen, betalingen, aanmaningen en Visma.', 'mobile' => true, 'actions' => [
            'crediteren' => ['Crediteren', 'Creditfacturen maken.'],
            'boekhouding' => ['Boekhouding-export', 'Facturen exporteren naar de boekhouding.'],
        ]],
        'rapportages' => ['group' => 'financieel', 'label' => 'Rapportages', 'description' => 'KPI\'s, verkooprapport en dashboard-cijfers.', 'mobile' => false, 'actions' => []],
        'webshop' => ['group' => 'webshop', 'label' => 'Webshop-inhoud', 'description' => 'Pagina\'s, menu, SEO en media.', 'mobile' => false, 'actions' => [
            'publiceren' => ['Publiceren', 'Wijzigingen op de webshop live zetten.'],
        ]],
        'nieuws' => ['group' => 'webshop', 'label' => 'Nieuws', 'description' => 'Berichten voor collega\'s en klanten.', 'mobile' => false, 'actions' => []],
        'instellingen' => ['group' => 'beheer', 'label' => 'Instellingen & koppelingen', 'description' => 'Beheer > Instellingen en Beheer > Koppelingen.', 'mobile' => false, 'actions' => []],
        'systeem' => ['group' => 'beheer', 'label' => 'Systeem', 'description' => 'Back-ups, bewaking, updates, logboek en audit.', 'mobile' => false, 'actions' => []],
    ];

    /** @var array<string, array{string, string}> The sensitive-data groups: label and description. */
    public const array SENSITIVE = [
        'inkoopprijzen' => ['Inkoopprijzen & kostprijs', 'Inkoopprijs, kostprijs, vrachtkosten, prijslijsten van leveranciers en bedragen op inkooporders.'],
        'marges' => ['Marges', 'Marge in procenten en euro\'s op artikelen, offertes en in rapporten.'],
        'nacalculatie' => ['Nacalculatie & winst', 'Kosten, opbrengst en marge per werkorder en zending, de kostprijs per uur en de KPI\'s winst en marge.'],
        'verkoopprijzen' => ['Verkoopprijzen & omzet', 'Bedragen op verkooporders, omzet-KPI\'s en het verkooprapport.'],
        'klantcontact' => ['Klant-contactgegevens', 'Telefoonnummer en e-mailadres van klanten.'],
    ];

    /**
     * Rights that only make sense together with sensitive data: whoever may change a record must see all its fields,
     * otherwise saving would wipe what the server left out. An invoice without amounts is no invoice.
     *
     * @var array<string, list<string>>
     */
    private const array DATA_NEEDS = [
        'offertes.bewerken' => ['gegevens.verkoopprijzen', 'gegevens.klantcontact'],
        'klanten.bewerken' => ['gegevens.klantcontact'],
        'verkooporders.bewerken' => ['gegevens.verkoopprijzen', 'gegevens.klantcontact'],
        'werkorders.bewerken' => ['gegevens.klantcontact'],
        'planning.bewerken' => ['gegevens.klantcontact'],
        'artikelen.prijzen' => ['gegevens.inkoopprijzen'],
        // An import writes prices, so it takes the right to change them.
        'artikelen.importexport' => ['artikelen.prijzen'],
        'inkoop.bewerken' => ['gegevens.inkoopprijzen'],
        'gegevens.nacalculatie' => ['gegevens.inkoopprijzen', 'gegevens.marges'],
        'facturen.inzien' => ['gegevens.verkoopprijzen', 'gegevens.klantcontact'],
    ];

    /**
     * What a right of the flat list of before ADR 0168 stands for now. Only for old release notes, whose audience is
     * written with those keys; roles themselves were converted by migration 0653.
     *
     * @var array<string, string>
     */
    public const array FORMER = [
        'voorraad' => 'artikelen.inzien',
        'orderpick' => 'magazijn.inzien',
        'werkorders' => 'werkorders.inzien',
        'planning' => 'planning.inzien',
        'offertes' => 'offertes.inzien',
        'klanten' => 'klanten.inzien',
        'facturen' => 'facturen.inzien',
        'nacalculatie' => 'gegevens.nacalculatie',
        'nieuws' => 'nieuws.bewerken',
        'uitvoerder' => 'werkorders.uitvoerder',
        'plannen' => 'plannen.inzien',
        'pwa' => 'mobiel.app',
    ];

    /**
     * The whole catalogue, in display order.
     *
     * @return array<string, Right>
     */
    public static function all(): array
    {
        /** @var array<string, Right>|null $catalogue */
        static $catalogue = null;

        return $catalogue ??= self::build();
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function exists(string $right): bool
    {
        return isset(self::all()[$right]);
    }

    public static function isLocked(string $right): bool
    {
        return self::all()[$right]['locked'] ?? false;
    }

    public static function label(string $right): string
    {
        return self::all()[$right]['label'] ?? $right;
    }

    /** True for rights with which someone can weaken the security of the whole app: 2FA is mandatory with them. */
    public static function requiresTwoFactor(string $right): bool
    {
        return $right === self::MANAGE || in_array(self::all()[$right]['domain'] ?? null, ['instellingen', 'systeem'], true);
    }

    public static function isDomain(string $name): bool
    {
        return isset(self::DOMAINS[$name]);
    }

    /**
     * The keys of which a route with `right:<spec>` asks at least one, for this HTTP method (see RequireRight).
     *
     * @return list<string>
     */
    public static function forRoute(string $spec, string $method): array
    {
        $level = in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true) ? self::VIEW : self::EDIT;

        $keys = [];
        foreach (explode('|', $spec) as $part) {
            if (self::isDomain($part)) {
                $keys[] = "$part.$level";
            }
            // `plannen` is a domain and the right of a customer for the own plans.
            if (! self::isDomain($part) || self::exists($part)) {
                $keys[] = $part;
            }
        }

        return $keys;
    }

    /**
     * The rights a role of this kind may be given (without the locked ones).
     *
     * @return list<string>
     */
    public static function forKind(string $kind): array
    {
        return array_keys(array_filter(self::all(), static fn (array $info): bool => ! $info['locked'] && in_array($kind, $info['kinds'], true)));
    }

    /**
     * The given rights plus everything they need, in catalogue order. Unknown keys are dropped.
     * Follows the whole chain: plannen.goedkeuren brings plannen.alle, which brings plannen.bewerken and plannen.inzien.
     *
     * @param  array<array-key, mixed>  $rights
     * @return list<string>
     */
    public static function withNeeds(array $rights): array
    {
        $catalogue = self::all();
        $set = [];
        $todo = array_values(array_filter($rights, is_string(...)));
        while ($todo !== []) {
            $right = array_pop($todo);
            if (isset($set[$right]) || ! isset($catalogue[$right])) {
                continue;
            }
            $set[$right] = true;
            array_push($todo, ...$catalogue[$right]['needs']);
        }

        return array_values(array_filter(array_keys($catalogue), static fn (string $key): bool => isset($set[$key])));
    }

    /**
     * @return array<string, Right>
     */
    private static function build(): array
    {
        $staff = [self::KIND_STAFF];
        $rights = [];
        foreach (self::DOMAINS as $domain => $info) {
            $below = [];
            foreach (self::LEVELS as $level => $label) {
                $rights["$domain.$level"] = self::right("{$info['label']}: ".mb_strtolower($label), $info['description'], $staff, $below, 'niveau', $domain);
                $below = ["$domain.$level"];
            }
            foreach ($info['actions'] as $action => [$label, $description]) {
                $needs = $domain === 'plannen' && $action === 'goedkeuren' ? ['plannen.alle'] : ["$domain.".self::EDIT];
                $rights["$domain.$action"] = self::right("{$info['label']}: ".mb_lcfirst($label), $description, $staff, $needs, 'actie', $domain);
            }
        }
        foreach (self::SENSITIVE as $group => [$label, $description]) {
            $rights["gegevens.$group"] = self::right($label, $description, $staff, [], 'gegevens', null);
        }
        $rights[self::MOBILE] = self::right('Mobiele app', 'De mobiele app op de telefoon (adres /pwa) gebruiken, met eigen taken en notities.', $staff, [], 'mobiel', null);
        foreach (self::DOMAINS as $domain => $info) {
            if ($info['mobile']) {
                $rights["mobiel.$domain"] = self::right("Mobiele app: {$info['label']}", "De schermen van {$info['label']} in de mobiele app. Wat ze tonen, volgt het niveau van het domein.", $staff, [self::MOBILE, "$domain.".self::VIEW], 'mobiel', $domain);
            }
        }
        $customer = [self::KIND_CUSTOMER];
        $rights['plannen'] = self::right('Eigen plannen (klant)', 'De eigen plannen tekenen en inzien.', $customer, [], 'klant', null);
        $rights['offertes.klant'] = self::right('Eigen offertes (klant)', 'De offertes die voor dit account klaarstaan inzien en accorderen of afwijzen.', $customer, [], 'klant', null);
        $rights['portaal'] = self::right('Klantportaal', 'Mijn portaal: offertes, afspraken, voortgang en het opleverdossier.', $customer, [], 'klant', null);
        foreach (self::DATA_NEEDS as $key => $needs) {
            array_push($rights[$key]['needs'], ...$needs);
        }
        $rights[self::MANAGE] = self::right('Gebruikers & rollen', 'Gebruikers, rollen en uitnodigingen; alleen de vaste rol Beheerder, met 2FA.', [], [], 'beheer', null, true);

        return $rights;
    }

    /**
     * @param  list<string>  $kinds
     * @param  list<string>  $needs
     * @return Right
     */
    private static function right(string $label, string $description, array $kinds, array $needs, string $type, ?string $domain, bool $locked = false): array
    {
        return ['label' => $label, 'description' => $description, 'kinds' => $kinds, 'locked' => $locked, 'needs' => $needs, 'type' => $type, 'domain' => $domain];
    }
}
