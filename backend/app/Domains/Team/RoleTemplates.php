<?php

namespace App\Domains\Team;

/**
 * Starting points for a role in the role editor (ADR 0168): the editor fills in the rights, after that they can be
 * changed freely. A template is not linked to the role.
 */
final class RoleTemplates
{
    private const array DOMAINS = ['plannen', 'offertes', 'klanten', 'verkooporders', 'werkorders', 'planning', 'artikelen', 'voorraad', 'inkoop', 'magazijn', 'facturen', 'rapportages', 'webshop', 'nieuws', 'instellingen', 'systeem'];

    /**
     * Levels per domain in the order of DOMAINS (0 Geen, 1 Inzien, 2 Bewerken, 3 Volledig), then the other rights.
     *
     * @var array<string, array{label: string, levels: list<int>, extra: list<string>}>
     */
    private const array TEMPLATES = [
        'verkoop' => ['label' => 'Verkoop', 'levels' => [2, 3, 2, 3, 1, 1, 1, 1, 0, 1, 1, 1, 2, 1, 0, 0], 'extra' => [
            'plannen.alle', 'offertes.alle', 'offertes.versturen', 'verkooporders.retour', 'gegevens.marges', 'gegevens.verkoopprijzen', 'gegevens.klantcontact',
        ]],
        'installateur' => ['label' => 'Installateur', 'levels' => [3, 3, 2, 1, 2, 1, 1, 2, 1, 0, 0, 0, 0, 1, 0, 0], 'extra' => [
            'plannen.alle', 'plannen.goedkeuren', 'offertes.alle', 'offertes.versturen', 'werkorders.uitvoerder', 'gegevens.marges', 'gegevens.verkoopprijzen', 'gegevens.klantcontact',
            'mobiel.werkorders', 'mobiel.planning', 'mobiel.klanten', 'mobiel.artikelen',
        ]],
        'planner' => ['label' => 'Planner', 'levels' => [0, 1, 1, 0, 2, 3, 0, 0, 0, 0, 0, 0, 0, 1, 0, 0], 'extra' => ['offertes.alle', 'gegevens.klantcontact']],
        'magazijn' => ['label' => 'Picker / Magazijn', 'levels' => [0, 0, 1, 1, 0, 0, 1, 2, 0, 3, 0, 0, 0, 1, 0, 0], 'extra' => [
            'voorraad.correctie', 'magazijn.labels', 'gegevens.klantcontact', 'mobiel.klanten', 'mobiel.artikelen', 'mobiel.voorraad', 'mobiel.magazijn',
        ]],
        'inkoper' => ['label' => 'Inkoper', 'levels' => [0, 0, 1, 1, 0, 0, 3, 2, 3, 1, 0, 1, 0, 1, 0, 0], 'extra' => [
            'artikelen.prijzen', 'artikelen.importexport', 'voorraad.correctie', 'inkoop.versturen', 'gegevens.inkoopprijzen', 'gegevens.verkoopprijzen', 'gegevens.klantcontact',
        ]],
        'boekhouding' => ['label' => 'Boekhouding', 'levels' => [0, 1, 1, 1, 1, 0, 1, 1, 1, 0, 3, 1, 0, 1, 1, 0], 'extra' => [
            'offertes.alle', 'facturen.crediteren', 'facturen.boekhouding', 'gegevens.inkoopprijzen', 'gegevens.marges', 'gegevens.nacalculatie', 'gegevens.verkoopprijzen', 'gegevens.klantcontact',
        ]],
    ];

    /**
     * @return list<array{key: string, label: string, rights: list<string>}>
     */
    public static function all(): array
    {
        $levels = array_keys(Rights::LEVELS);
        $templates = [];
        foreach (self::TEMPLATES as $key => $template) {
            $rights = $template['extra'];
            foreach ($template['levels'] as $index => $level) {
                if ($level > 0) {
                    $rights[] = self::DOMAINS[$index].'.'.$levels[$level - 1];
                }
            }
            $templates[] = ['key' => $key, 'label' => $template['label'], 'rights' => Rights::withNeeds($rights)];
        }

        return $templates;
    }
}
