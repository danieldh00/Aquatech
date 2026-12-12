<?php

namespace App\Domains\News\Console;

use App\Domains\News\NewsImport;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;

/**
 * Imports the messages and visits of the old page Nieuws (docs/OMZETTING.md, step 4). Run it with --droog first:
 * that only shows the counts. Safe to run more than once.
 */
final class ImportNewsCommand extends Command
{
    protected $signature = 'import:nieuws
        {--droog : Alleen tellen, niets schrijven}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Zet de nieuwsberichten en het moment "gezien" over uit de oude database';

    public function handle(NewsImport $import): int
    {
        $legacy = LegacySchema::fromConfig();
        if (! $legacy->has('tenants')) {
            $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

            return self::SUCCESS;
        }
        $slug = $this->option('organisatie');
        $dryRun = (bool) $this->option('droog');
        $counts = $import->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $dryRun);

        $this->table(['Wat', 'Aantal'], [
            ['Berichten', $counts['messages']],
            ['Nieuw', $counts['new']],
            ['Bijgewerkt', $counts['updated']],
            ['Ingekort (titel 120 / tekst 4000 tekens)', $counts['shortened']],
            ['Zonder gekoppelde schrijver (alleen naam)', $counts['without_author']],
            ['Bezoeken "gezien"', $counts['visits']],
        ]);
        $this->info($dryRun ? 'Droogloop: er is niets geschreven.' : 'Klaar.');

        return self::SUCCESS;
    }
}
