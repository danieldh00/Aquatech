<?php

namespace App\Domains\Planner\Console;

use App\Domains\Mail\LegacyMailImport;
use App\Domains\Planner\LegacyPlanImport;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Takes the plans and the own sprinkler library of the old application over (ADR 0075). With --auto it runs by itself
 * at every start of the migrate container until no plan waits for its owner any more; by hand it is the fallback (with
 * --dry-run first). Safe to run more than once.
 */
final class ImportLegacyPlansCommand extends Command
{
    protected $signature = 'planner:import-oud
        {--auto : Start van de container (migrate): tot alle plannen een eigenaar hebben, nooit een fout}
        {--dry-run : Alleen tellen, niets opslaan}
        {--sleutelbestand= : Bestand met de hoofdsleutel van de oude app (voor de bewaarde tekeningen van het meetcorpus)}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Neem de beregeningsplannen en de eigen sproeierbibliotheek over uit de oude app';

    public function handle(LegacyPlanImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto && $settings->isStored('plannerImport')) {
            return self::SUCCESS;
        }

        // Two starts at the same moment (two containers, or by hand during a start) must not take a plan over twice.
        $lock = Cache::lock('planner:import-oud', 1800);
        if (! $lock->get()) {
            $this->warn('Plannen worden al overgenomen door een andere opdracht: deze slaat over.');

            return self::SUCCESS;
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('plans')) {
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
            $this->warn('Plannen overnemen uit de oude app mislukt: '.Takeover::failed('planner', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        } finally {
            $lock->release();
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        } elseif ($auto) {
            Takeover::succeeded('planner');
            // A plan whose staff member is not here yet, or a drawing that needs the old key, comes along at the next start;
            // only then is the step done.
            if ($counts['plans_waiting'] === 0 && $counts['corpus_waiting'] === 0) {
                $settings->set('plannerImport', ['at' => now()->toIso8601String(), ...$counts]);
            }
        }

        return self::SUCCESS;
    }
}
