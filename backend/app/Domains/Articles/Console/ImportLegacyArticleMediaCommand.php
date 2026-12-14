<?php

namespace App\Domains\Articles\Console;

use App\Domains\Articles\Media\LegacyArticleMediaImport;
use App\Domains\Mail\LegacyMailImport;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the pictures and PDFs of articles over from the old app (ADR 0146). With --auto it runs by itself at the first
 * start (container migrate), after the articles; without the master key of the old app everything waits and the next
 * start tries again. By hand it is the fallback (with --dry-run first). Safe to run more than once.
 */
final class ImportLegacyArticleMediaCommand extends Command
{
    protected $signature = 'artikelmedia:import-oud
        {--auto : Eerste start (container migrate): één keer, pas als de artikelen er zijn, nooit een fout}
        {--dry-run : Alles doen en terugdraaien: alleen de aantallen tonen}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}
        {--sleutelbestand= : Bestand met de hoofdsleutel van de oude app; met --auto uit LEGACY_MASTER_KEY_FILE}';

    protected $description = 'Neem afbeeldingen en PDF\'s van artikelen over uit de oude app';

    public function handle(LegacyArticleMediaImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto) {
            if ($settings->isStored('articleMediaImport')) {
                return self::SUCCESS;
            }
            if (! $settings->isStored('articlesImport')) {
                $this->warn('Afbeeldingen en PDF\'s van artikelen wachten tot de artikelen zijn overgenomen.');

                return self::SUCCESS;
            }
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('stock_items')) {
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
            $this->warn('Afbeeldingen en PDF\'s van artikelen overnemen mislukt: '.Takeover::failed('artikelmedia', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        } elseif ($auto && $counts['images_waiting'] + $counts['documents_waiting'] > 0) {
            // The files need the key of the old app: try again at the next start; what is here already stays.
            $this->warn('Afbeeldingen en PDF\'s van artikelen wachten op de hoofdsleutel van de oude app (LEGACY_MASTER_KEY_FILE).');
        } elseif ($auto && $counts['images_unreadable'] + $counts['documents_unreadable'] > 0) {
            // Opening failed: most likely a wrong or damaged key file. Not remembered, so the next start tries again.
            $this->warn('Afbeeldingen en PDF\'s van artikelen konden niet worden geopend met de hoofdsleutel van de oude app (LEGACY_MASTER_KEY_FILE): controleer de sleutel.');
            Takeover::failed('artikelmedia', new \RuntimeException('Bestanden niet te openen met de oude hoofdsleutel.'));
        } elseif ($auto) {
            Takeover::succeeded('artikelmedia');
            $settings->set('articleMediaImport', ['at' => now()->toIso8601String(), ...$counts]);
        }

        return self::SUCCESS;
    }
}
