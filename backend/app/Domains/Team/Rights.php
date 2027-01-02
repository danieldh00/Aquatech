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
 * Purchasing, purchase prices, margins and costing are locked too (Melding: TAK-0350): only the fixed role beheerder has
 * them, and that role always has every staff right. One person can differ from the role (the column `users.right_changes`).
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

    /** @var list<string> Whoever has any right on one of these domains must use 2FA (ADR 0198). */
    private const array TWO_FACTOR_DOMAINS = ['klanten', 'offertes', 'verkooporders', 'facturen', 'instellingen', 'systeem'];

    /** The right of someone who carries out work orders. */
    private const string FITTER = 'werkorders.uitvoerder';

    /** @var list<string> What such a person may have of those domains without 2FA. */
    private const array FITTER_MAY = ['klanten.inzien', 'mobiel.klanten'];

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
        'rapportages' => ['group' => 'financieel', 'label' => 'Rapportages', 'description' => 'KPI\'s, verkooprapport, dashboard- en websitecijfers.', 'mobile' => true, 'actions' => []],
        'webshop' => ['group' => 'webshop', 'label' => 'Webshop-inhoud', 'description' => 'Pagina\'s, menu, SEO en media.', 'mobile' => false, 'actions' => [
            'publiceren' => ['Publiceren', 'Wijzigingen op de webshop live zetten.'],
        ]],
        'website' => ['group' => 'webshop', 'label' => 'Website aquatechservice.nl', 'description' => 'Pagina\'s, diensten, projecten, reviews en foto\'s van de website.', 'mobile' => false, 'actions' => [
            'publiceren' => ['Publiceren', 'Pagina\'s uit de paginabouwer live zetten.'],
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
        'artikelprijzen' => ['Verkoopprijs per artikel', 'De verkoopprijs van een los artikel, ook in de planner en op etiketten.'],
        'projectbedragen' => ['Projectbedragen, omzet en uurtarief', 'Aanneemsom, totalen en regelbedragen van offertes, orders, werkorders en facturen, de omzet en het uurtarief.'],
        'klantcontact' => ['Klant-contactgegevens', 'Telefoonnummer en e-mailadres van klanten.'],
    ];

    /**
     * Only for the fixed role beheerder (Melding: TAK-0350), just like every right that needs one of these: what the
     * organisation pays and earns stays with the administrator.
     *
     * @var list<string>
     */
    public const array ADMIN_ONLY = [
        'inkoop.inzien', 'inkoop.bewerken', 'inkoop.volledig', 'inkoop.versturen', 'mobiel.inkoop', 'gegevens.inkoopprijzen', 'gegevens.marges', 'gegevens.nacalculatie',
    ];

    /**
     * Rights that only make sense together with sensitive data: whoever may change a record must see all its fields,
     * otherwise saving would wipe what the server left out. An invoice without amounts is no invoice.
     *
     * @var array<string, list<string>>
     */
    private const array DATA_NEEDS = [
        'offertes.bewerken' => ['gegevens.artikelprijzen', 'gegevens.projectbedragen', 'gegevens.klantcontact'],
        'klanten.bewerken' => ['gegevens.klantcontact'],
        'verkooporders.bewerken' => ['gegevens.artikelprijzen', 'gegevens.projectbedragen', 'gegevens.klantcontact'],
        'werkorders.bewerken' => ['gegevens.klantcontact'],
        'planning.bewerken' => ['gegevens.klantcontact'],
        'artikelen.prijzen' => ['gegevens.inkoopprijzen'],
        'inkoop.bewerken' => ['gegevens.inkoopprijzen'],
        'gegevens.nacalculatie' => ['gegevens.inkoopprijzen', 'gegevens.marges'],
        'facturen.bewerken' => ['gegevens.artikelprijzen'],
        'facturen.inzien' => ['gegevens.projectbedragen', 'gegevens.klantcontact'],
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

    /**
     * Whether someone with these rights must use 2FA (ADR 0198): `beheer` and every right on settings or the system, and
     * every right on customers, quotes, sales orders or invoices. Someone who carries out work orders sees customers for the
     * job, so only viewing them does not count then: fitters keep signing in with a password.
     *
     * @param  list<string>  $rights  all rights of the person
     */
    public static function requireTwoFactor(array $rights): bool
    {
        $exempt = in_array(self::FITTER, $rights, true) ? self::FITTER_MAY : [];

        return array_any($rights, static fn (string $right): bool => $right === self::MANAGE
            || (in_array(self::all()[$right]['domain'] ?? null, self::TWO_FACTOR_DOMAINS, true) && ! in_array($right, $exempt, true)));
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
     * Every right of the fixed role beheerder: all staff rights, also the ones added after the role was stored.
     *
     * @return list<string>
     */
    public static function forAdmin(): array
    {
        return array_keys(array_filter(self::all(), static fn (array $info): bool => $info['kinds'] !== [self::KIND_CUSTOMER]));
    }

    /**
     * What a role gives: the stored rights with everything they need. The fixed role beheerder always has everything;
     * a locked right that another role would still hold does not count.
     *
     * @param  array<array-key, mixed>  $stored
     * @return list<string>
     */
    public static function ofRole(array $stored): array
    {
        if (in_array(self::MANAGE, $stored, true)) {
            return self::forAdmin();
        }

        return array_values(array_filter(self::withNeeds($stored), static fn (string $right): bool => ! self::isLocked($right)));
    }

    /**
     * What one person may do: the rights of the role plus the extra ones, minus the taken ones. Taking a right away also
     * takes every right that needs it. Nothing changes for the fixed role beheerder.
     *
     * @param  array<array-key, mixed>  $stored  the rights of the role
     * @param  array<array-key, mixed>  $added
     * @param  array<array-key, mixed>  $removed
     * @return list<string>
     */
    public static function ofPerson(array $stored, array $added, array $removed): array
    {
        if (($added === [] && $removed === []) || in_array(self::MANAGE, $stored, true)) {
            return self::ofRole($stored);
        }

        return array_values(array_filter(
            self::ofRole([...$stored, ...array_filter($added, static fn (mixed $right): bool => $right !== self::MANAGE)]),
            static fn (string $right): bool => ! array_any(self::withNeeds([$right]), static fn (string $needed): bool => in_array($needed, $removed, true)),
        ));
    }

    /**
     * How the wanted rights of a person differ from the role, in the form ofPerson() reads.
     *
     * @param  array<array-key, mixed>  $stored  the rights of the role
     * @param  array<array-key, mixed>  $wanted
     * @return array{added: list<string>, removed: list<string>}
     */
    public static function differences(array $stored, array $wanted): array
    {
        $role = self::ofRole($stored);
        $person = self::ofRole(array_filter($wanted, static fn (mixed $right): bool => $right !== self::MANAGE));

        return ['added' => array_values(array_diff($person, $role)), 'removed' => array_values(array_diff($role, $person))];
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
            if (isset($rights[$key])) {
                $rights[$key] = [...$rights[$key], 'needs' => [...$rights[$key]['needs'], ...$needs]];
            }
        }
        foreach ($rights as $key => $info) {
            $rights[$key] = [...$info, 'locked' => self::isAdminOnly($key, $rights)];
        }
        $rights[self::MANAGE] = self::right('Gebruikers & rollen', 'Gebruikers, rollen en uitnodigingen; alleen de vaste rol Beheerder, met 2FA.', [], [], 'beheer', null, true);

        return $rights;
    }

    /**
     * On the list ADMIN_ONLY, or out of reach because it needs one of those, along the whole chain.
     *
     * @param  array<string, Right>  $rights
     */
    private static function isAdminOnly(string $key, array $rights): bool
    {
        return in_array($key, self::ADMIN_ONLY, true) || array_any($rights[$key]['needs'] ?? [], static fn (string $needed): bool => self::isAdminOnly($needed, $rights));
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
