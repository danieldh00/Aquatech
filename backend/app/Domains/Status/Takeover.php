<?php

namespace App\Domains\Status;

use App\Domains\Settings\Settings;

/**
 * The automatic first-start take-over from the old app, in the order the container runs it (docs/omzetting/cutover.md):
 * each step remembers its outcome in an internal setting. This class only reads those, for Beheer; the order here and
 * in `ops/docker/app/entrypoint.sh` is the same list.
 */
final class Takeover
{
    /** @var list<array{key: string, label: string, setting: string}> */
    public const array STEPS = [
        ['key' => 'mail', 'label' => 'E-mailinstellingen', 'setting' => 'mailImport'],
        ['key' => 'klanten', 'label' => 'Klanten en debiteuren', 'setting' => 'customersImport'],
        ['key' => 'artikelen', 'label' => 'Leveranciers en artikelen', 'setting' => 'articlesImport'],
        ['key' => 'voorraad', 'label' => 'Voorraad', 'setting' => 'stockImport'],
        ['key' => 'inkoop', 'label' => 'Inkoop', 'setting' => 'purchasingImport'],
        ['key' => 'facturen', 'label' => 'Facturen', 'setting' => 'invoicesImport'],
    ];

    /**
     * `state` is `done` (ran) or `waiting` (not yet: no old data, or waiting for an earlier step).
     *
     * @return list<array{key: string, label: string, state: string, at: string|null, counts: array<string, int>}>
     */
    public function steps(): array
    {
        $settings = new Settings;
        $steps = [];
        foreach (self::STEPS as $step) {
            $stored = $settings->array($step['setting']);
            $counts = [];
            foreach ($stored as $name => $value) {
                if (is_int($value)) {
                    $counts[(string) $name] = $value;
                }
            }
            $steps[] = [
                'key' => $step['key'], 'label' => $step['label'], 'state' => $settings->isStored($step['setting']) ? 'done' : 'waiting',
                'at' => is_string($stored['at'] ?? null) ? $stored['at'] : null, 'counts' => $counts,
            ];
        }

        return $steps;
    }
}
