<?php

namespace App\Domains\Status;

use App\Domains\Settings\Settings;
use Illuminate\Database\QueryException;
use Throwable;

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
        ['key' => 'instellingen', 'label' => 'Instellingen, rollen en medewerkers', 'setting' => 'settingsImport'],
        ['key' => 'klanten', 'label' => 'Klanten en debiteuren', 'setting' => 'customersImport'],
        ['key' => 'artikelen', 'label' => 'Leveranciers en artikelen', 'setting' => 'articlesImport'],
        ['key' => 'artikelmedia', 'label' => "Afbeeldingen en PDF's van artikelen", 'setting' => 'articleMediaImport'],
        ['key' => 'voorraad', 'label' => 'Voorraad', 'setting' => 'stockImport'],
        ['key' => 'inkoop', 'label' => 'Inkoop', 'setting' => 'purchasingImport'],
        ['key' => 'tellingen', 'label' => 'Voorraadtellingen', 'setting' => 'stockCountImport'],
        ['key' => 'webshop', 'label' => 'Webshopbestellingen', 'setting' => 'webshopImport'],
        ['key' => 'webshop-inhoud', 'label' => "Webshop-inhoud (blokken, menu, pagina's)", 'setting' => 'shopContentImport'],
        ['key' => 'facturen', 'label' => 'Facturen', 'setting' => 'invoicesImport'],
        ['key' => 'visma', 'label' => 'Visma-koppeling', 'setting' => 'vismaImport'],
        ['key' => 'factuurbetalingen', 'label' => 'Online factuurbetalingen en betalingsherinneringen', 'setting' => 'invoicePaymentsImport'],
        ['key' => 'ai-koppeling', 'label' => 'AI-koppelingen', 'setting' => 'aiConnectorImport'],
        ['key' => 'offertes', 'label' => 'Offertes', 'setting' => 'quotesImport'],
        ['key' => 'planner', 'label' => 'Beregeningsplannen', 'setting' => 'plannerImport'],
        ['key' => 'werkorders', 'label' => 'Werkorders en uren', 'setting' => 'workOrdersImport'],
        ['key' => 'meldingen', 'label' => 'Meldingen van klanten', 'setting' => 'serviceRequestsImport'],
        ['key' => 'nieuws', 'label' => 'Nieuwsberichten', 'setting' => 'newsImport'],
        ['key' => 'historie', 'label' => 'Plangeschiedenis, AI-gebruik en auditlog', 'setting' => 'historyImport'],
    ];

    /**
     * Remembers that a step failed at this start (moment only, shown in Beheer) and returns a description that is safe
     * for the container log (`$record` is false for a manual or dry run, which must not change the screen): for a database error only the SQLSTATE, because its message holds the SQL with the values
     * (customer and article data).
     */
    public static function failed(string $key, Throwable $exception, bool $record = true): string
    {
        if ($record) {
            // Never an error of its own: the database may be exactly what failed, and the start must go on.
            try {
                $settings = new Settings;
                $settings->set('takeoverFailures', [...$settings->array('takeoverFailures'), $key => now()->toIso8601String()]);
            } catch (Throwable) {
                // Nothing more to do: the step is tried again at the next start anyway.
            }
        }

        return $exception instanceof QueryException ? 'databasefout (SQLSTATE '.$exception->getCode().')' : $exception->getMessage();
    }

    /** Clears the failure of a step that now ran. */
    public static function succeeded(string $key): void
    {
        $settings = new Settings;
        $failures = $settings->array('takeoverFailures');
        unset($failures[$key]);
        $settings->set('takeoverFailures', $failures);
    }

    /**
     * `state` is `done` (ran), `failed` (failed at the last start, tried again at the next) or `waiting` (not yet: no old data,
     * or waiting for an earlier step).
     *
     * @return list<array{key: string, label: string, state: string, at: string|null, counts: array<string, int>}>
     */
    public function steps(): array
    {
        $settings = new Settings;
        $failures = $settings->array('takeoverFailures');
        $steps = [];
        foreach (self::STEPS as $step) {
            $stored = $settings->array($step['setting']);
            $counts = [];
            foreach ($stored as $name => $value) {
                if (is_int($value)) {
                    $counts[(string) $name] = $value;
                }
            }
            $failedAt = $failures[$step['key']] ?? null;
            $done = $settings->isStored($step['setting']);
            $steps[] = [
                'key' => $step['key'], 'label' => $step['label'], 'state' => $done ? 'done' : (is_string($failedAt) ? 'failed' : 'waiting'),
                'at' => $done ? (is_string($stored['at'] ?? null) ? $stored['at'] : null) : (is_string($failedAt) ? $failedAt : null), 'counts' => $counts,
            ];
        }

        return $steps;
    }
}
