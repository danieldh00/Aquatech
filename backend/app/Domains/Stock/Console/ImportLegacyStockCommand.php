<?php

namespace App\Domains\Stock\Console;

use App\Domains\Articles\Article;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Domains\Stock\LegacyStockImport;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the stock levels, layers, movements and reservations of the old app over (ADR 0037). With --auto it runs by itself
 * at the first start (container migrate), once, after the articles are here; by hand it is the fallback
 * (with --dry-run first). Safe to run more than once.
 */
final class ImportLegacyStockCommand extends Command
{
    protected $signature = 'voorraad:import-oud
        {--auto : Eerste start (container migrate): één keer, pas als de artikelen er zijn, nooit een fout}
        {--dry-run : Alles doen en terugdraaien: alleen de aantallen tonen}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Neem voorraadstanden, lagen, mutaties en reserveringen over uit de oude app';

    public function handle(LegacyStockImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto) {
            // Runs at every start of the migrate container: once, and only when the articles are here.
            if ($settings->isStored('stockImport') || ! Article::query()->exists()) {
                return self::SUCCESS;
            }
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('stock_items')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $slug = $this->option('organisatie');
            $dryRun = ! $auto && (bool) $this->option('dry-run');
            $counts = $import->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $dryRun);
        } catch (Throwable $exception) {
            $this->warn('Voorraad overnemen uit de oude app mislukt: '.Takeover::failed('voorraad', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        } elseif ($auto) {
            Takeover::succeeded('voorraad');
            $settings->set('stockImport', ['at' => now()->toIso8601String(), ...$counts]);
        }

        return self::SUCCESS;
    }
}
