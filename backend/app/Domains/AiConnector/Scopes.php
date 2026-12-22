<?php

namespace App\Domains\AiConnector;

use App\Models\User;

/**
 * What an AI app can ask for through the AI connection (OAuth scopes), with the text on the consent screen and the
 * rights a user needs for it (any one of them). Same keys as the old application. The tools behind these scopes move
 * with their domain; the consent only ever grants scopes the user's role allows.
 */
final class Scopes
{
    /** @var array<string, array{label: string, rights: list<string>}> */
    private const array CATALOGUE = [
        'klanten.lezen' => ['label' => 'Klanten zoeken (naam, adres, e-mail, telefoon)', 'rights' => ['offertes.inzien', 'klanten.inzien']],
        'klanten.aanmaken' => ['label' => 'Nieuwe klanten aanmaken (particulier, adres via de postcode)', 'rights' => ['klanten.bewerken']],
        'artikelen.lezen' => ['label' => 'Artikelen en verkoopprijzen opzoeken', 'rights' => ['offertes.inzien', 'artikelen.inzien', 'werkorders.inzien']],
        'offertes.concept' => ['label' => 'Concept-offertes aanmaken (nooit versturen, wijzigen of verwijderen)', 'rights' => ['offertes.bewerken']],
        'werkorders.concept' => ['label' => 'Concept-werkorders aanmaken (status Nieuw, niet ingepland; nooit wijzigen of verwijderen)', 'rights' => ['werkorders.bewerken']],
        'werkregistratie.boeken' => ['label' => 'Uren en materiaal boeken op werkorders (alleen op je eigen naam; wijzigen of verwijderen doe je in AquaTech)', 'rights' => ['werkorders.bewerken']],
        'plannen.concept' => ['label' => 'Beregeningsplannen maken uit een tekening (als concept) en je eigen plannen bekijken', 'rights' => ['plannen.bewerken']],
        'rapporten.excel' => ['label' => 'Rapporten als Excel-bestand klaarzetten (urenstaat, openstaande facturen, voorraadlijst; wat jouw rol mag zien)', 'rights' => ['werkorders.inzien', 'facturen.inzien', 'voorraad.inzien']],
        'status.lezen' => ['label' => 'De status van offertes, werkorders, facturen en bestellingen opvragen (wat jouw rol mag zien)', 'rights' => ['offertes.inzien', 'werkorders.inzien', 'facturen.inzien', 'verkooporders.inzien']],
        'facturen.lezen' => ['label' => 'Openstaande facturen en wat klanten nog moeten betalen bekijken', 'rights' => ['facturen.inzien']],
    ];

    /** A request may name at most this many scopes. */
    private const int MAX_REQUESTED = 10;

    /**
     * @return array<string, array{label: string, rights: list<string>}>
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

    public static function label(string $scope): string
    {
        return self::CATALOGUE[$scope]['label'] ?? $scope;
    }

    /**
     * Reads the space separated `scope` parameter. Empty means everything; null means an unknown scope (or too many).
     *
     * @return list<string>|null
     */
    public static function parse(string $value): ?array
    {
        $requested = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($requested === []) {
            return self::keys();
        }
        if (count($requested) > self::MAX_REQUESTED) {
            return null;
        }
        foreach ($requested as $scope) {
            if (! isset(self::CATALOGUE[$scope])) {
                return null;
            }
        }

        return array_values(array_unique($requested));
    }

    /** True when the user's role currently has one of the rights this scope needs. */
    public static function allows(User $user, string $scope): bool
    {
        foreach (self::CATALOGUE[$scope]['rights'] ?? [] as $right) {
            if ($user->hasRight($right)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The scopes from the list this user may grant, in catalogue order.
     *
     * @param  list<string>  $scopes
     * @return list<string>
     */
    public static function allowedFor(User $user, array $scopes): array
    {
        return array_values(array_filter(self::keys(), static fn (string $scope): bool => in_array($scope, $scopes, true) && self::allows($user, $scope)));
    }
}
