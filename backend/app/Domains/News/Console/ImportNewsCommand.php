<?php

namespace App\Domains\News\Console;

use App\Domains\News\NewsImport;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Imports the messages and visits of the old page Nieuws (docs/OMZETTING.md, step 4). With --auto it runs by itself at the
 * first start (container migrate), once, after the staff accounts are here; by hand run it with --droog first: that
 * only shows the counts. Safe to run more than once.
 */
final class ImportNewsCommand extends Command
{
    protected $signature = 'import:nieuws
        {--auto : Eerste start (container migrate): één keer, pas als de medewerkers er zijn, nooit een fout}
        {--droog : Alleen tellen, niets schrijven}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Zet de nieuwsberichten en het moment "gezien" over uit de oude database';

    public function handle(NewsImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto) {
            if ($settings->isStored('newsImport')) {
                return self::SUCCESS;
            }
            // Authors and visits are matched on e-mail address: wait until the staff accounts are here.
            if (! $settings->isStored('settingsImport')) {
                $this->warn('Nieuws overnemen wacht tot de instellingen en medewerkers zijn overgenomen.');

                return self::SUCCESS;
            }
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('tenants')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $slug = $this->option('organisatie');
            $dryRun = ! $auto && (bool) $this->option('droog');
            $counts = $import->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $dryRun);
        } catch (Throwable $exception) {
            $this->warn('Nieuws overnemen uit de oude app mislukt: '.Takeover::failed('nieuws', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Wat', 'Aantal'], [
            ['Berichten', $counts['messages']],
            ['Nieuw', $counts['new']],
            ['Bijgewerkt', $counts['updated']],
            ['Ingekort (titel 120 / tekst 4000 tekens)', $counts['shortened']],
            ['Zonder gekoppelde schrijver (alleen naam)', $counts['without_author']],
            ['Bezoeken "gezien"', $counts['visits']],
        ]);
        $this->info($dryRun ? 'Droogloop: er is niets geschreven.' : 'Klaar.');
        if ($auto) {
            Takeover::succeeded('nieuws');
            $settings->set('newsImport', ['at' => now()->toIso8601String(), ...$counts]);
        }

        return self::SUCCESS;
    }
}
