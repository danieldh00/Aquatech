<?php

namespace App\Domains\Invoices\Console;

use App\Domains\Invoices\Visma\LegacyVismaImport;
use App\Domains\Mail\LegacyMailImport;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the Visma connection of the old app over (ADR 0051): which invoices and customers are already in Visma, the
 * choices, the app registration and the encrypted secrets. Run it after facturen:import-oud, with --dry-run first.
 * Safe to run again.
 */
final class ImportLegacyVismaCommand extends Command
{
    protected $signature = 'visma:import-oud
        {--auto : Eerste start (container migrate): één keer, na de facturen, met de sleutel uit LEGACY_MASTER_KEY_FILE, nooit een fout}
        {--dry-run : Alles doen en daarna terugdraaien}
        {--sleutelbestand= : Bestand met de hoofdsleutel van de oude app (AQUATECH_MASTER_KEY_FILE); nodig voor het clientgeheim en de verbinding}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Neem de Visma-koppeling over uit de oude app (na facturen:import-oud) (veilig opnieuw te draaien)';

    private const array SECRET_STATES = [
        'imported' => 'overgenomen',
        'missing' => 'niet ingesteld in de oude app',
        'no_key' => 'niet gelezen: geef --sleutelbestand',
        'unreadable' => 'niet te lezen met deze sleutel',
    ];

    public function handle(LegacyVismaImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto) {
            // Waits for the invoices: a link to an invoice that is not here yet would be lost, and that invoice would
            // later go to Visma a second time.
            if ($settings->isStored('vismaImport')) {
                return self::SUCCESS;
            }
            if (! $settings->isStored('invoicesImport')) {
                $this->warn('Visma overnemen wacht tot de facturen zijn overgenomen.');

                return self::SUCCESS;
            }
        }
        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('settings') || ! $legacy->has('invoices')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }

            $masterKey = null;
            $keyFile = $auto ? config()->string('database.legacy_master_key_file') : $this->option('sleutelbestand');
            if (is_string($keyFile) && $keyFile !== '') {
                $raw = is_readable($keyFile) ? file_get_contents($keyFile) : false;
                if ($raw === false) {
                    $this->error('Sleutelbestand niet leesbaar.');

                    return self::FAILURE;
                }
                $masterKey = LegacyMailImport::parseMasterKey($raw);
            }

            $slug = $this->option('organisatie');
            $dryRun = ! $auto && (bool) $this->option('dry-run');
            $result = $import->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $masterKey, $dryRun);
        } catch (Throwable $exception) {
            if ($auto) {
                $this->warn('Visma overnemen uit de oude app mislukt: '.Takeover::failed('visma', $exception));

                return self::SUCCESS;
            }
            $this->error('Overnemen mislukt: '.Takeover::failed('visma', $exception, false));

            return self::FAILURE;
        }
        // A secret that could not be read (no key yet) is tried again at the next start; the rest is safe to repeat.
        if ($auto && ! in_array($result['client_secret'], ['no_key', 'unreadable'], true) && ! in_array($result['refresh_token'], ['no_key', 'unreadable'], true)) {
            Takeover::succeeded('visma');
            $settings->set('vismaImport', ['at' => now()->toIso8601String(), ...array_filter($result, is_int(...))]);
        }

        $this->table(['Onderdeel', 'Uitkomst'], [
            ['Facturen al in Visma (overgenomen)', (string) $result['invoices']],
            ['Facturen al gekoppeld', (string) $result['invoices_existing']],
            ['Facturen niet gevonden (eerst facturen:import-oud)', (string) $result['invoices_missing']],
            ['Klanten in Visma (overgenomen)', (string) $result['customers']],
            ['Klanten al gekoppeld', (string) $result['customers_existing']],
            ['Debiteuren niet gevonden (eerst klanten:import-oud)', (string) $result['customers_missing']],
            ['Keuzes (artikelen, termijn, automatisch)', $result['choices'] ? 'overgenomen' : 'niet ingesteld in de oude app'],
            ['App-gegevens (client-id, omgeving)', $result['app'] ? 'overgenomen' : 'niet ingesteld in de oude app'],
            ['Clientgeheim', self::SECRET_STATES[$result['client_secret']] ?? $result['client_secret']],
            ['Verbinding (refresh token)', self::SECRET_STATES[$result['refresh_token']] ?? $result['refresh_token']],
        ]);
        if ($result['invoices_missing'] > 0) {
            $this->warn('Niet alle facturen staan hier: draai eerst facturen:import-oud, anders gaan ze opnieuw naar Visma.');
        }
        $this->warn($dryRun ? 'Proefrun: er is niets opgeslagen.' : 'Opgeslagen.');

        return self::SUCCESS;
    }
}
