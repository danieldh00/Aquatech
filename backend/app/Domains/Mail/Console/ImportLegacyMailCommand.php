<?php

namespace App\Domains\Mail\Console;

use App\Domains\Mail\LegacyMailImport;
use App\Domains\Mail\MailAccount;
use App\Domains\Settings\Settings;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the Microsoft Graph settings of the old app over (ADR 0047), so the "wachtwoord instellen" mails of the
 * switch-over can go out. With --auto it runs by itself at the first start (container migrate); by hand it is only a
 * fallback (with --dry-run first). Safe to run more than once (the values are replaced).
 */
final class ImportLegacyMailCommand extends Command
{
    protected $signature = 'mail:import-oud
        {--auto : Eerste start (container migrate): alleen als de mail hier nog niet is ingesteld, nooit een fout}
        {--dry-run : Alleen laten zien wat er zou gebeuren, niets opslaan}
        {--sleutelbestand= : Bestand met de hoofdsleutel van de oude app (AQUATECH_MASTER_KEY_FILE); nodig voor het geheim}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Neem de mailinstellingen (Microsoft Graph) over uit de oude app';

    public function handle(LegacyMailImport $import, MailAccount $account): int
    {
        $auto = (bool) $this->option('auto');
        if ($auto) {
            // Runs at every start of the migrate container: only once, only while the mail is not set here, and it
            // never stops the start. The master key comes from the environment (LEGACY_MASTER_KEY_FILE).
            if ($account->hasOwnSettings() || (new Settings)->isStored('mailImport')) {
                return self::SUCCESS;
            }
            try {
                return $this->takeOver($import, true);
            } catch (Throwable $exception) {
                $this->warn('Mail overnemen uit de oude app overgeslagen: '.$exception->getMessage());

                return self::SUCCESS;
            }
        }

        return $this->takeOver($import, false);
    }

    private function takeOver(LegacyMailImport $import, bool $auto): int
    {
        $legacy = LegacySchema::fromConfig();
        if (! $legacy->has('settings')) {
            $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

            return self::SUCCESS;
        }

        $masterKey = null;
        $keyFile = $auto ? config()->string('database.legacy_master_key_file') : $this->option('sleutelbestand');
        if (is_string($keyFile) && $keyFile !== '') {
            $raw = is_readable($keyFile) ? file_get_contents($keyFile) : false;
            if ($raw === false) {
                $this->error('Sleutelbestand niet leesbaar.');

                return self::FAILURE;
            }
            try {
                $masterKey = LegacyMailImport::parseMasterKey($raw);
            } catch (Throwable $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
        }

        $slug = $this->option('organisatie');
        $dryRun = ! $auto && (bool) $this->option('dry-run');
        $result = $import->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $masterKey, $dryRun);

        $secret = [
            'imported' => 'gevonden en leesbaar',
            'missing' => 'niet ingesteld in de oude app',
            'no_key' => 'niet gelezen (geef --sleutelbestand)',
            'unreadable' => 'niet te ontsleutelen (verkeerde hoofdsleutel?)',
        ][$result['secret']];
        $this->table(['Onderdeel', 'Uitkomst'], [
            ['Soort in de oude app', $result['mode']],
            ['Tenant-id', $result['tenant'] ? 'gevonden' : 'ontbreekt'],
            ['Client-id', $result['client'] ? 'gevonden' : 'ontbreekt'],
            ['Afzender', $result['sender'] ? 'gevonden' : 'ontbreekt'],
            ['Clientgeheim', $secret],
        ]);

        if ($result['mode'] !== 'graph') {
            $this->warn('De oude app verstuurt niet via Microsoft Graph. Vul Graph in bij Beheer > Koppelingen > Microsoft 365.');
        }
        if ($auto && $result['secret'] !== 'no_key') {
            // Remembered also when nothing usable was found, so it runs once and the screen can say why. Without the
            // master key it is not remembered: the next start tries again once the key is there.
            (new Settings)->set('mailImport', ['at' => now()->toIso8601String(), ...$result]);
        }
        if (! $result['tenant'] || ! $result['client'] || ! $result['sender']) {
            $this->warn('Niet alles gevonden: er is niets opgeslagen. Vul de mail in bij Beheer > Koppelingen > Microsoft 365.');

            return $auto ? self::SUCCESS : self::FAILURE;
        }
        if ($result['secret'] !== 'imported') {
            $this->warn('Zonder clientgeheim gaat de mail nog niet via deze instellingen; vul het geheim in bij Beheer > Koppelingen > Microsoft 365.');
        }
        if ($dryRun) {
            $this->info('Proefrun: er is niets opgeslagen.');
        } elseif ($result['written']) {
            $this->info('Opgeslagen. Stuur nu een testmail (Beheer > Koppelingen > Microsoft 365) voordat je gebruikers uitnodigt.');
        }

        return self::SUCCESS;
    }
}
