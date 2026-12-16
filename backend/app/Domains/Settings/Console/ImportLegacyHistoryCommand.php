<?php

namespace App\Domains\Settings\Console;

use App\Domains\Settings\Legacy\LegacyHistoryImport;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Models\User;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the plan timeline, the AI usage and the audit log of the old app over (TAK-0098). With --auto it runs by
 * itself at the start of the migrate container, once, after the staff accounts are here; by hand it is the fallback
 * (with --dry-run first). Safe to run more than once: a row that is here (by id) is left alone.
 */
final class ImportLegacyHistoryCommand extends Command
{
    protected $signature = 'historie:import-oud
        {--auto : Start van de container (migrate): één keer, pas als de medewerkers er zijn, nooit een fout}
        {--dry-run : Alles doen en terugdraaien: alleen de aantallen tonen}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Neem plangeschiedenis, AI-gebruik en auditlog over uit de oude app';

    public function handle(LegacyHistoryImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto && ($settings->isStored('historyImport') || ! User::query()->exists())) {
            return self::SUCCESS;
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('users')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $slug = $this->option('organisatie');
            $dryRun = ! $auto && (bool) $this->option('dry-run');
            $counts = $import->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $dryRun);
        } catch (Throwable $exception) {
            $this->warn('Geschiedenis overnemen uit de oude app mislukt: '.Takeover::failed('historie', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        } elseif ($auto) {
            Takeover::succeeded('historie');
            $settings->set('historyImport', ['at' => now()->toIso8601String(), ...$counts]);
        }

        return self::SUCCESS;
    }
}
