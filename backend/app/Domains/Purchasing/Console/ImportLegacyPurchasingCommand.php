<?php

namespace App\Domains\Purchasing\Console;

use App\Domains\Articles\Article;
use App\Domains\Purchasing\LegacyPurchasingImport;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Domains\Suppliers\Supplier;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the purchase orders, price lists and list prices of the old app over (ADR 0036). With --auto it runs by itself
 * at the first start (container migrate), once, after the articles and suppliers are here; by hand it is the fallback
 * (with --dry-run first). Safe to run more than once.
 */
final class ImportLegacyPurchasingCommand extends Command
{
    protected $signature = 'inkoop:import-oud
        {--auto : Eerste start (container migrate): één keer, pas als artikelen en leveranciers er zijn, nooit een fout}
        {--dry-run : Alles doen en terugdraaien: alleen de aantallen tonen}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Neem inkooporders, prijslijsten en lijstprijzen over uit de oude app';

    public function handle(LegacyPurchasingImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto) {
            // Runs at every start of the migrate container: once, and only when what the orders point to is here.
            if ($settings->isStored('purchasingImport') || ! Article::query()->exists() || ! Supplier::query()->exists()) {
                return self::SUCCESS;
            }
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('purchase_orders')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $slug = $this->option('organisatie');
            $dryRun = ! $auto && (bool) $this->option('dry-run');
            $counts = $import->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $dryRun);
        } catch (Throwable $exception) {
            $this->warn('Inkoop overnemen uit de oude app mislukt: '.Takeover::failed('inkoop', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        } elseif ($auto) {
            Takeover::succeeded('inkoop');
            $settings->set('purchasingImport', ['at' => now()->toIso8601String(), ...$counts]);
        }

        return self::SUCCESS;
    }
}
