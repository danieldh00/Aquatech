<?php

namespace App\Domains\Articles\Console;

use App\Domains\Articles\LegacyArticleImporter;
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

    public function handle(LegacyArticleImporter $importer, ConnectionResolverInterface $connections): int
    {
        if ((bool) $this->option('auto')) {
            return $this->takeOver($importer);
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
            $this->line('Afbeeldingen en PDF\'s zijn niet overgenomen (versleuteld met de sleutel van de oude app): upload ze opnieuw op het artikelscherm.');
        }

        return self::SUCCESS;
    }

    /**
     * First start (container migrate): once, from the old schema in this database, and never an error that stops the
     * start. The outcome is remembered in the internal setting `articlesImport` (also when nothing was there to take over);
     * a failed run is not remembered, so the next start tries again (the import is safe to repeat).
     */
    private function takeOver(LegacyArticleImporter $importer): int
    {
        $settings = new Settings;
        if ($settings->isStored('articlesImport')) {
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

        return self::SUCCESS;
    }
}
