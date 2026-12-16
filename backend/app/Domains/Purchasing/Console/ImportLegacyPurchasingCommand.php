<?php

namespace App\Domains\Purchasing\Console;

use App\Domains\Articles\Article;
use App\Domains\Mail\LegacyMailImport;
use App\Domains\Purchasing\LegacyPurchaseOrderExtras;
use App\Domains\Purchasing\LegacyPurchasingImport;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Domains\Suppliers\Supplier;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the purchase orders, price lists and list prices of the old app over (ADR 0036). With --auto it runs by itself
 * at the first start (container migrate), once, after the articles and suppliers are here; by hand it is the fallback
 * (with --dry-run first). Safe to run more than once.
 */
final class ImportLegacyPurchasingCommand extends Command
{
    protected $signature = 'inkoop:import-oud
        {--auto : Eerste start (container migrate): één keer, pas als artikelen en leveranciers er zijn, nooit een fout}
        {--dry-run : Alles doen en terugdraaien: alleen de aantallen tonen}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Neem inkooporders, prijslijsten en lijstprijzen over uit de oude app';

    public function handle(LegacyPurchasingImport $import, LegacyPurchaseOrderExtras $extras): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto) {
            // Runs at every start of the migrate container: once, and only when what the orders point to is here.
            if ($settings->isStored('purchasingImport')) {
                $this->takeOverExtras($extras, $settings);

                return self::SUCCESS;
            }
            if (! Article::query()->exists() || ! Supplier::query()->exists()) {
                return self::SUCCESS;
            }
        }

        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('purchase_orders')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $slug = $this->option('organisatie');
            $dryRun = ! $auto && (bool) $this->option('dry-run');
            $counts = $import->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $dryRun);
        } catch (Throwable $exception) {
            $this->warn('Inkoop overnemen uit de oude app mislukt: '.Takeover::failed('inkoop', $exception, $auto));

            return $auto ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        } elseif ($auto) {
            Takeover::succeeded('inkoop');
            $settings->set('purchasingImport', ['at' => now()->toIso8601String(), ...$counts]);
            $this->takeOverExtras($extras, $settings);
        }

        return self::SUCCESS;
    }

    /**
     * Once, after the orders: the stored supplier PDFs and the manufacturer name and note of the lines (TAK-0098). The
     * PDFs need the master key of the old app (LEGACY_MASTER_KEY_FILE); while they wait, or cannot be opened, the
     * outcome is not remembered and the next start tries again. A failure never stops the start.
     */
    private function takeOverExtras(LegacyPurchaseOrderExtras $extras, Settings $settings): void
    {
        if ($settings->isStored('purchaseExtrasImport')) {
            return;
        }
        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('purchase_orders')) {
                return;
            }
            $keyFile = config()->string('database.legacy_master_key_file');
            $masterKey = $keyFile !== '' && is_readable($keyFile) ? LegacyMailImport::parseMasterKey((string) file_get_contents($keyFile)) : null;
            $counts = $extras->run($legacy, $legacy->mainTenantId(), false, $masterKey);
        } catch (Throwable $exception) {
            $this->warn('Inkoopdocumenten overnemen uit de oude app mislukt: '.Takeover::failed('inkoop', $exception));

            return;
        }
        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($counts['documents_waiting'] > 0) {
            $this->warn('Inkoopdocumenten wachten op de hoofdsleutel van de oude app (LEGACY_MASTER_KEY_FILE).');

            return;
        }
        if ($counts['documents_unreadable'] > 0) {
            // Like the article media: most likely a wrong key file, so not remembered and tried again at the next start.
            $this->warn('Inkoopdocumenten konden niet worden geopend met de hoofdsleutel van de oude app (LEGACY_MASTER_KEY_FILE): controleer de sleutel.');

            return;
        }
        $settings->set('purchaseExtrasImport', ['at' => now()->toIso8601String(), ...$counts]);
    }
}
