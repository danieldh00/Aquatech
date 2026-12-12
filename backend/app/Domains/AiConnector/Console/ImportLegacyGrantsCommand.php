<?php

namespace App\Domains\AiConnector\Console;

use App\Domains\AiConnector\LegacyGrantImport;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the connected AI apps of the old application over (ADR 0065). With --auto it runs by itself at every start of
 * the migrate container until no consent waits for its user any more; by hand it is the fallback (with --dry-run first).
 * Safe to run more than once.
 */
final class ImportLegacyGrantsCommand extends Command
{
    protected $signature = 'ai-koppeling:import-oud
        {--auto : Start van de container (migrate): tot alle koppelingen een gebruiker hebben, nooit een fout}
        {--dry-run : Alleen tellen, niets opslaan}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Neem de gekoppelde AI-apps (AI-koppeling) over uit de oude app';

    public function handle(LegacyGrantImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto && $settings->isStored('aiConnectorImport')) {
            return self::SUCCESS;
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('oauth_grants')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $slug = $this->option('organisatie');
            $dryRun = ! $auto && (bool) $this->option('dry-run');
            $counts = $import->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $dryRun);
        } catch (Throwable $exception) {
            $this->warn('AI-koppelingen overnemen uit de oude app mislukt: '.Takeover::failed('ai-koppeling', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        } elseif ($auto) {
            Takeover::succeeded('ai-koppeling');
            // A consent whose user is not here yet comes along at the next start; only then is the step done.
            if ($counts['grants_waiting'] === 0) {
                $settings->set('aiConnectorImport', ['at' => now()->toIso8601String(), ...$counts]);
            }
        }

        return self::SUCCESS;
    }
}
