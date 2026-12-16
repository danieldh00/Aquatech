<?php

namespace App\Domains\Stock\Console;

use App\Domains\Articles\Article;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Domains\StockCounts\LegacyStockCountImport;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the stock counts of the old app over with their lines and entries (TAK-0098). With --auto it runs by itself at
 * the start of the migrate container, once, after the articles are here; by hand it is the fallback (with --dry-run
 * first). Safe to run more than once: what exists (by id) is left alone.
 */
final class ImportLegacyStockCountsCommand extends Command
{
    protected $signature = 'tellingen:import-oud
        {--auto : Eerste start (container migrate): één keer, pas als de artikelen er zijn, nooit een fout}
        {--dry-run : Alles doen en terugdraaien: alleen de aantallen tonen}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Neem voorraadtellingen met regels en invoer over uit de oude app';

    public function handle(LegacyStockCountImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto && ($settings->isStored('stockCountImport') || ! Article::query()->exists())) {
            return self::SUCCESS;
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('stock_counts')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $slug = $this->option('organisatie');
            $dryRun = ! $auto && (bool) $this->option('dry-run');
            $counts = $import->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $dryRun);
        } catch (Throwable $exception) {
            $this->warn('Voorraadtellingen overnemen uit de oude app mislukt: '.Takeover::failed('voorraadtellingen', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        } elseif ($auto) {
            Takeover::succeeded('voorraadtellingen');
            $settings->set('stockCountImport', ['at' => now()->toIso8601String(), ...$counts]);
        }

        return self::SUCCESS;
    }
}
