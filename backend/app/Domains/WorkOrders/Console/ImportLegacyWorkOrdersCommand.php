<?php

namespace App\Domains\WorkOrders\Console;

use App\Domains\Mail\LegacyMailImport;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Domains\WorkOrders\LegacyWorkOrderImport;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the work orders, booked hours, used material, photos and appointment links of the old app over (ADR 0080, 0081). With --auto it runs by itself
 * at the first start (container migrate), once, after the customers and the stock are here; by hand it is the
 * fallback (with --dry-run first). Safe to run more than once.
 */
final class ImportLegacyWorkOrdersCommand extends Command
{
    protected $signature = 'werkorders:import-oud
        {--auto : Eerste start (container migrate): één keer, pas als klanten en voorraad er zijn, nooit een fout}
        {--dry-run : Alles doen en terugdraaien: alleen de aantallen tonen}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}
        {--sleutelbestand= : Bestand met de hoofdsleutel van de oude app (voor foto\'s en afspraaklinks); met --auto uit LEGACY_MASTER_KEY_FILE}';

    protected $description = 'Neem werkorders, uren en materiaalverbruik over uit de oude app';

    public function handle(LegacyWorkOrderImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto) {
            if ($settings->isStored('workOrdersImport')) {
                return self::SUCCESS;
            }
            // Customers keep their link and material its article: wait until both are here.
            if (! $settings->isStored('customersImport') || ! $settings->isStored('stockImport')) {
                $this->warn('Werkorders overnemen wacht tot klanten en voorraad zijn overgenomen.');

                return self::SUCCESS;
            }
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('work_orders')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $masterKey = null;
            $keyFile = $auto ? config()->string('database.legacy_master_key_file') : $this->option('sleutelbestand');
            if (is_string($keyFile) && $keyFile !== '' && is_readable($keyFile)) {
                $masterKey = LegacyMailImport::parseMasterKey((string) file_get_contents($keyFile));
            } elseif (is_string($keyFile) && $keyFile !== '' && ! $auto) {
                $this->error('Sleutelbestand niet leesbaar.');

                return self::FAILURE;
            }
            $slug = $this->option('organisatie');
            $dryRun = ! $auto && (bool) $this->option('dry-run');
            $counts = $import->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $dryRun, $masterKey);
        } catch (Throwable $exception) {
            $this->warn('Werkorders overnemen uit de oude app mislukt: '.Takeover::failed('werkorders', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        } elseif ($auto && $counts['photos_waiting'] > 0) {
            // Photos need the key of the old app: try again at the next start; what is here already stays.
            $this->warn("Foto's van werkorders wachten op de hoofdsleutel van de oude app (LEGACY_MASTER_KEY_FILE).");
        } elseif ($auto) {
            Takeover::succeeded('werkorders');
            $settings->set('workOrdersImport', ['at' => now()->toIso8601String(), ...$counts]);
        }

        return self::SUCCESS;
    }
}
