<?php

namespace App\Domains\Webshop\Console;

use App\Domains\Mail\LegacyMailImport;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Domains\Webshop\Content\LegacyShopContentImport;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the webshop content of the old app over (ADR 0138): blocks of the start page, menu tree, pages and pictures.
 * With --auto it runs by itself at the first start (container migrate), once; the pictures wait for the master key of
 * the old app. By hand it is the fallback (with --dry-run first). Safe to run more than once.
 */
final class ImportLegacyShopContentCommand extends Command
{
    protected $signature = 'webshop-inhoud:import-oud
        {--auto : Eerste start (container migrate): één keer, nooit een fout}
        {--dry-run : Alles doen en terugdraaien: alleen de aantallen tonen}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}
        {--sleutelbestand= : Bestand met de hoofdsleutel van de oude app (voor de afbeeldingen); met --auto uit LEGACY_MASTER_KEY_FILE}';

    protected $description = 'Neem de webshop-inhoud (blokken, menu, pagina\'s, afbeeldingen) over uit de oude app';

    public function handle(LegacyShopContentImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto && $settings->isStored('shopContentImport')) {
            return self::SUCCESS;
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('shop_content') && ! $legacy->has('shop_images')) {
                $this->warn('Geen oude webshop-inhoud gevonden (LEGACY_DB_SCHEMA): niets te doen.');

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
            $this->warn('Webshop-inhoud overnemen uit de oude app mislukt: '.Takeover::failed('webshop-inhoud', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        } elseif ($auto && $counts['images_waiting'] > 0) {
            // Pictures need the key of the old app: try again at the next start; what is here already stays.
            $this->warn('Afbeeldingen van de webshop-inhoud wachten op de hoofdsleutel van de oude app (LEGACY_MASTER_KEY_FILE).');
        } elseif ($auto) {
            Takeover::succeeded('webshop-inhoud');
            $settings->set('shopContentImport', ['at' => now()->toIso8601String(), ...$counts]);
        }

        return self::SUCCESS;
    }
}
