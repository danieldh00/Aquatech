<?php

namespace App\Domains\Articles\Console;

use App\Domains\Articles\LegacyArticleImporter;
use App\Domains\Articles\LegacyPriceFactorImport;
use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Copies the suppliers, catalogue and articles of the old app into this database (ADR 0042). The old database is only read.
 * Run it with --dry-run first: that does everything and then rolls back, and shows what would happen.
 */
final class ImportLegacyArticlesCommand extends Command
{
    protected $signature = 'artikelen:import-oud
        {--url= : Connection URL of the old database (postgres://user:pass@host:5432/db); without it the connection "legacy" of config/database.php is used}
        {--schema=aquatech : Schema of the old hub in that database}
        {--auto : Eerste start (container migrate): één keer, uit het oude schema van LEGACY_DB_SCHEMA in dezelfde database, nooit een fout}
        {--dry-run : Do everything, then roll back}';

    protected $description = 'Neem leveranciers, indeling en artikelen over uit de oude database (veilig opnieuw te draaien)';

    public function handle(LegacyArticleImporter $importer, ConnectionResolverInterface $connections, LegacyPriceFactorImport $priceFactors): int
    {
        if ((bool) $this->option('auto')) {
            return $this->takeOver($importer, $priceFactors);
        }
        $url = $this->option('url');
        $name = 'legacy';
        if (is_string($url) && $url !== '') {
            $default = config('database.connections.pgsql');
            config(['database.connections.legacy' => [...(is_array($default) ? $default : []), 'driver' => 'pgsql', 'url' => $url]]);
            DB::purge($name);
        } elseif (config('database.connections.legacy') === null) {
            $this->error('Geef --url of stel de verbinding "legacy" in.');

            return self::FAILURE;
        }

        try {
            $legacy = $connections->connection($name);
            assert($legacy instanceof Connection);
            $schema = $this->option('schema');
            $counts = $importer->run($legacy, is_string($schema) ? $schema : 'aquatech', (bool) $this->option('dry-run'));
        } catch (Throwable $exception) {
            $this->error('Overnemen mislukt: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($this->option('dry-run')) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        }
        if ($counts['images_skipped'] + $counts['documents_skipped'] > 0) {
            $this->line('Afbeeldingen en PDF\'s komen met een eigen stap: php artisan artikelmedia:import-oud --sleutelbestand=<hoofdsleutel oude app>.');
        }

        return self::SUCCESS;
    }

    /**
     * First start (container migrate): once, from the old schema in this database, and never an error that stops the
     * start. The outcome is remembered in the internal setting `articlesImport` (also when nothing was there to take over);
     * a failed run is not remembered, so the next start tries again (the import is safe to repeat).
     */
    private function takeOver(LegacyArticleImporter $importer, LegacyPriceFactorImport $priceFactors): int
    {
        $settings = new Settings;
        if ($settings->isStored('articlesImport')) {
            $this->retryDroppedPackagings($importer, $settings);
            $this->retryOwnUnits($importer, $settings);
            $this->takeOverPriceFactors($priceFactors, $settings);

            return self::SUCCESS;
        }
        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('tenants')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $counts = $importer->run(DB::connection(), config()->string('database.legacy_schema'), false);
        } catch (Throwable $exception) {
            $this->warn('Artikelen overnemen uit de oude app mislukt: '.Takeover::failed('artikelen', $exception));

            return self::SUCCESS;
        }
        Takeover::succeeded('artikelen');
        $settings->set('articlesImport', ['at' => now()->toIso8601String(), ...$counts]);
        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        $this->takeOverPriceFactors($priceFactors, $settings);

        return self::SUCCESS;
    }

    /**
     * Once: the first import took only the units that articles used, so own units of the old app that no article used
     * yet were missing (TAK-0098). This takes only the units again. A failure never stops the start.
     */
    private function retryOwnUnits(LegacyArticleImporter $importer, Settings $settings): void
    {
        $stored = $settings->array('articlesImport');
        if (isset($stored['units_retried_at'])) {
            return;
        }
        try {
            if (! LegacySchema::fromConfig()->has('stock_items')) {
                return;
            }
            $counts = $importer->runUnits(DB::connection(), config()->string('database.legacy_schema'));
        } catch (Throwable $exception) {
            $this->warn('Eenheden opnieuw overnemen mislukt: '.Takeover::failed('artikelen', $exception, false));

            return;
        }
        $before = $stored['units'] ?? 0;
        $settings->set('articlesImport', [...$settings->array('articlesImport'), 'units' => (is_int($before) ? $before : 0) + $counts['units'], 'units_retried_at' => now()->toIso8601String()]);
        $this->info('Eenheden opnieuw overgenomen: '.json_encode($counts));
    }

    /**
     * Once: an import that dropped packagings (before codes longer than 10 characters were kept) takes only the
     * packagings again, so the packaging choice in the shop gets its data (TAK-0089). A failure never stops the start.
     */
    private function retryDroppedPackagings(LegacyArticleImporter $importer, Settings $settings): void
    {
        $stored = $settings->array('articlesImport');
        $dropped = $stored['packagings_dropped'] ?? 0;
        $before = $stored['packagings'] ?? 0;
        if (! is_int($dropped) || $dropped < 1 || isset($stored['packagings_retried_at'])) {
            return;
        }
        try {
            if (! LegacySchema::fromConfig()->has('item_packagings')) {
                return;
            }
            $counts = $importer->runPackagings(DB::connection(), config()->string('database.legacy_schema'));
        } catch (Throwable $exception) {
            $this->warn('Verpakkingen opnieuw overnemen mislukt: '.Takeover::failed('artikelen', $exception, false));

            return;
        }
        $settings->set('articlesImport', [...$stored, 'packagings' => (is_int($before) ? $before : 0) + $counts['packagings'], 'packagings_dropped' => $counts['packagings_dropped'], 'packagings_retried_at' => now()->toIso8601String()]);
        $this->info('Verpakkingen opnieuw overgenomen: '.json_encode($counts));
    }

    /**
     * The old price factors (setting `priceFactors`, from the archive of `instellingen:import-oud`) go into the price
     * settings once, after the suppliers and categories are here. Without the archive (that step has not run yet) it
     * waits for the next start; a failure never stops the start. The outcome is kept in `priceFactorsImport`.
     */
    private function takeOverPriceFactors(LegacyPriceFactorImport $priceFactors, Settings $settings): void
    {
        if ($settings->isStored('priceFactorsImport') || ! $settings->isStored(ParkedSettings::KEY)) {
            return;
        }
        try {
            $parked = new ParkedSettings($settings);
            $counts = $parked->has('priceFactors') ? $priceFactors->run($parked->value('priceFactors'), $this->menuSlugNames()) : [];
        } catch (Throwable $exception) {
            $this->warn('Prijsfactoren overnemen uit de oude app mislukt: '.Takeover::failed('artikelen', $exception));

            return;
        }
        $settings->set('priceFactorsImport', ['at' => now()->toIso8601String(), ...$counts]);
        if (($counts['categories_skipped'] ?? 0) > 0) {
            // Not retried automatically: without a published old menu the default tree applied, so a retry gives the same.
            $this->warn('Prijsfactoren: '.$counts['categories_skipped'].' categorie(ën) niet gevonden; zet ze met het prijsfactorscherm.');
        }
        $this->info('Prijsfactoren overgenomen: '.json_encode($counts));
    }

    /**
     * Slug => name of the nodes of the old webshop menu (published, else draft), to find the article category that an
     * old price factor per category belongs to. Empty without the old menu.
     *
     * @return array<string, string>
     */
    private function menuSlugNames(): array
    {
        $legacy = LegacySchema::fromConfig();
        if (! $legacy->has('shop_content')) {
            return [];
        }
        $row = $legacy->table('shop_content')->where('tenant_id', $legacy->mainTenantId())->where('key', 'menu')->first(['draft', 'published']);
        $tree = json_decode(is_string($row?->published) ? $row->published : (is_string($row?->draft) ? $row->draft : '[]'), true);
        $names = [];
        $walk = static function (mixed $nodes) use (&$walk, &$names): void {
            foreach (is_array($nodes) ? $nodes : [] as $node) {
                if (! is_array($node)) {
                    continue;
                }
                if (is_string($node['slug'] ?? null) && is_string($node['name'] ?? null)) {
                    $names[$node['slug']] = $node['name'];
                }
                $walk($node['children'] ?? null);
            }
        };
        $walk($tree);

        return $names;
    }
}
