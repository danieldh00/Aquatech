<?php

namespace App\Domains\Quotes\Console;

use App\Domains\Mail\LegacyMailImport;
use App\Domains\Quotes\LegacyQuoteImporter;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Copies the quotes of the old app into this database (ADR 0070). The old database is only read (schema of
 * LEGACY_DB_SCHEMA in the same database). Run it with --dry-run first: that does everything and then rolls back.
 */
final class ImportLegacyQuotesCommand extends Command
{
    protected $signature = 'offertes:import-oud
        {--organisatie= : Slug van de organisatie in de oude app (leeg = de hoofdorganisatie)}
        {--sleutelbestand= : Hoofdsleutel van de oude app, zodat de links van de klant ook voor medewerkers zichtbaar blijven}
        {--auto : Eerste start (container migrate): één keer, na de facturen, met de sleutel uit LEGACY_MASTER_KEY_FILE, nooit een fout}
        {--dry-run : Do everything, then roll back}';

    protected $description = 'Neem offertes over uit de oude database (eerst klanten:import-oud en facturen:import-oud) (veilig opnieuw te draaien)';

    public function handle(LegacyQuoteImporter $importer): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto) {
            if ($settings->isStored('quotesImport')) {
                return self::SUCCESS;
            }
            // Waits for the invoices (and so for the customers): an invoice of an old quote points to it by id.
            if (! $settings->isStored('invoicesImport')) {
                $this->warn('Offertes overnemen wacht tot de facturen zijn overgenomen.');

                return self::SUCCESS;
            }
        }
        $dryRun = ! $auto && (bool) $this->option('dry-run');
        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('quotes')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $masterKey = null;
            $keyFile = $auto ? config()->string('database.legacy_master_key_file') : $this->option('sleutelbestand');
            if (is_string($keyFile) && $keyFile !== '') {
                $raw = is_readable($keyFile) ? file_get_contents($keyFile) : false;
                if ($raw !== false) {
                    $masterKey = LegacyMailImport::parseMasterKey($raw);
                } elseif (! $auto) {
                    $this->error('Sleutelbestand niet leesbaar.');

                    return self::FAILURE;
                }
            }
            $slug = $this->option('organisatie');
            $counts = $importer->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $masterKey, $dryRun);
        } catch (Throwable $exception) {
            if ($auto) {
                $this->warn('Offertes overnemen uit de oude app mislukt: '.Takeover::failed('offertes', $exception));

                return self::SUCCESS;
            }
            $this->error('Overnemen mislukt: '.Takeover::failed('offertes', $exception, false));

            return self::FAILURE;
        }
        if ($auto) {
            Takeover::succeeded('offertes');
            $settings->set('quotesImport', ['at' => now()->toIso8601String(), ...$counts]);
        }
        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($counts['links_without_token'] > 0) {
            $this->line('Een aantal klantlinks werkt nog, maar kan zonder de oude hoofdsleutel niet opnieuw worden getoond.');
        }
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        }

        return self::SUCCESS;
    }
}
