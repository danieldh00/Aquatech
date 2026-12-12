<?php

namespace App\Domains\Settings\Console;

use App\Domains\Mail\LegacyMailImport;
use App\Domains\Settings\Legacy\LegacySettingsImport;
use App\Domains\Settings\Legacy\LegacySettingsMap;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Domains\Team\LegacyTeamImport;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes every setting, the roles and the staff accounts of the old app over (ADR 0085). With --auto it runs by itself
 * at the first start (container migrate) and is remembered in `settingsImport`; without the master key it is not
 * remembered, so the next start tries again for the secrets. By hand it is only a fallback (with --dry-run first).
 * Safe to run more than once: a setting that is set here is never overwritten, an existing account never touched.
 */
final class ImportLegacySettingsCommand extends Command
{
    protected $signature = 'instellingen:import-oud
        {--auto : Eerste start (container migrate): één keer, nooit een fout}
        {--dry-run : Alleen laten zien wat er zou gebeuren, niets opslaan}
        {--sleutelbestand= : Bestand met de hoofdsleutel van de oude app (AQUATECH_MASTER_KEY_FILE); nodig voor de geheimen}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Neem alle instellingen, rollen en medewerkers over uit de oude app';

    public function handle(LegacySettingsImport $import, LegacyTeamImport $team): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto && $settings->isStored('settingsImport')) {
            return self::SUCCESS;
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('settings')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $masterKey = $this->masterKey($auto);
            $slug = $this->option('organisatie');
            $dryRun = ! $auto && (bool) $this->option('dry-run');
            $tenantId = $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null);
            $result = $import->run($legacy, $tenantId, $masterKey, $dryRun);
            $counts = $team->run($legacy, $tenantId, $dryRun, $masterKey);
        } catch (Throwable $exception) {
            $this->warn('Instellingen overnemen uit de oude app mislukt: '.Takeover::failed('instellingen', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        }

        $rows = [];
        foreach ($result['outcomes'] as $key => $outcome) {
            $rows[] = [$key, LegacySettingsMap::MAP[$key]['status'] ?? 'onbekend', $outcome];
        }
        $this->table(['Instelling', 'Soort', 'Uitkomst'], $rows);
        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($result['missing_key']) {
            $this->warn('Geheimen niet gelezen: geef --sleutelbestand (of LEGACY_MASTER_KEY_FILE bij de eerste start).');
        }

        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        } elseif ($auto) {
            Takeover::succeeded('instellingen');
            if (! $result['missing_key']) {
                $taken = count(array_filter($result['outcomes'], static fn (string $outcome): bool => str_starts_with($outcome, LegacySettingsImport::TAKEN)));
                $settings->set('settingsImport', [
                    'at' => now()->toIso8601String(), 'settings_taken' => $taken, 'settings_archived' => $result['archived'],
                    'secrets_opened' => $result['secrets_opened'], 'secrets_unreadable' => $result['secrets_unreadable'], ...$counts,
                ]);
            }
        }

        return self::SUCCESS;
    }

    /** The master key of the old app: from the environment at the first start, from --sleutelbestand by hand. */
    private function masterKey(bool $auto): ?string
    {
        $keyFile = $auto ? config('database.legacy_master_key_file') : $this->option('sleutelbestand');
        if (! is_string($keyFile) || $keyFile === '') {
            return null;
        }
        $raw = is_readable($keyFile) ? file_get_contents($keyFile) : false;
        if ($raw === false) {
            throw new \RuntimeException('Sleutelbestand niet leesbaar.');
        }

        return LegacyMailImport::parseMasterKey($raw);
    }
}
