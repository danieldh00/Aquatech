<?php

namespace App\Domains\Klanten\Console;

use App\Domains\Klanten\LegacyCustomerImporter;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Copies the customers and debtors of the old app into this database (ADR 0023). The old database is only read.
 * Run it with --dry-run first: that does everything and then rolls back, and shows what would happen.
 */
final class ImportLegacyCustomersCommand extends Command
{
    protected $signature = 'klanten:import-oud
        {--url= : Connection URL of the old database (postgres://user:pass@host:5432/db); without it the connection "legacy" of config/database.php is used}
        {--schema=aquatech : Schema of the old hub in that database}
        {--auto : Eerste start (container migrate): één keer, uit het oude schema van LEGACY_DB_SCHEMA in dezelfde database, nooit een fout}
        {--dry-run : Do everything, then roll back}';

    protected $description = 'Neem klanten en debiteuren over uit de oude database (veilig opnieuw te draaien)';

    public function handle(LegacyCustomerImporter $importer, ConnectionResolverInterface $connections): int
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
        if ($counts['customers_with_login'] > $counts['logins_linked']) {
            $this->line('Klanten die in de oude app konden inloggen en hier nog geen account hebben, nodig je uit op de klantkaart (knop Uitnodigen).');
        }

        return self::SUCCESS;
    }

    /**
     * First start (container migrate): once, from the old schema in this database, and never an error that stops the
     * start. The outcome is remembered in the internal setting `customersImport` (also when nothing was there to take over);
     * a failed run is not remembered, so the next start tries again (the import is safe to repeat).
     */
    private function takeOver(LegacyCustomerImporter $importer): int
    {
        $settings = new Settings;
        if ($settings->isStored('customersImport')) {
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
            $this->warn('Klanten overnemen uit de oude app mislukt: '.Takeover::failed('klanten', $exception));

            return self::SUCCESS;
        }
        Takeover::succeeded('klanten');
        $settings->set('customersImport', ['at' => now()->toIso8601String(), ...$counts]);
        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));

        return self::SUCCESS;
    }
}
