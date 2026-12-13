<?php

namespace App\Domains\Webshop\Console;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Domains\Webshop\LegacyShopTermsImport;
use App\Domains\Webshop\Orders\LegacyOrderImporter;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes the webshop orders of the old app over (ADR 0049). It needs the customers and articles first
 * (`klanten:import-oud`, `artikelen:import-oud`), so the orders can be linked to them. With --auto it runs by itself
 * at the first start (container migrate), once the customers and articles are here; by hand it is a fallback (with
 * --dry-run first). Safe to run more than once: an order that is here is never overwritten.
 */
final class ImportLegacyOrdersCommand extends Command
{
    protected $signature = 'webshop:import-oud
        {--auto : Eerste start (container migrate): wacht op klanten en artikelen, draait één keer, nooit een fout}
        {--dry-run : Alles uitvoeren en daarna terugdraaien, niets opslaan}
        {--organisatie= : Organisatiecode (slug) in de oude app; standaard de hoofdorganisatie}';

    protected $description = 'Neem de webshopbestellingen over uit de oude app (veilig opnieuw te draaien)';

    public function handle(LegacyOrderImporter $importer, CustomerDirectory $customers, ArticleDirectory $articles, LegacyShopTermsImport $terms): int
    {
        $auto = (bool) $this->option('auto');
        if ($auto) {
            if ($articles->any()) {
                $this->takeOverShopTerms($terms);
                $this->takeOverCategoryNames($terms);
            }
            // Runs at every start of the migrate container: once, and only when customers and articles are here, so
            // the orders can be linked to them. Never stops the start; a failure is shown in Beheer and tried again.
            if ((new Settings)->isStored('webshopImport') || ! $customers->any() || ! $articles->any()) {
                return self::SUCCESS;
            }
            try {
                return $this->takeOver($importer, true);
            } catch (Throwable $exception) {
                $this->warn('Webshopbestellingen overnemen uit de oude app overgeslagen: '.Takeover::failed('webshop', $exception));

                return self::SUCCESS;
            }
        }

        return $this->takeOver($importer, false);
    }

    /**
     * Once the articles are here: which old articles were in the shop, with their price change and wholesale terms
     * (`shop_article_terms`). Without it the shop stays empty. Remembered in `shopTermsImport`; a failure is shown in
     * Beheer (step webshop) and tried again at the next start, never stops the start.
     */
    private function takeOverShopTerms(LegacyShopTermsImport $terms): void
    {
        $settings = new Settings;
        if ($settings->isStored('shopTermsImport')) {
            return;
        }
        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('stock_items')) {
                return;
            }
            $counts = $terms->run($legacy, $legacy->mainTenantId());
        } catch (Throwable $exception) {
            $this->warn('Webshopvoorwaarden van artikelen overnemen mislukt: '.Takeover::failed('webshop', $exception));

            return;
        }
        $settings->set('shopTermsImport', ['at' => now()->toIso8601String(), ...$counts]);
        $this->info('Artikelen in de webshop overgenomen: '.json_encode($counts));
    }

    /**
     * After the terms: the old shop category names of articles without an own category, for display only (TAK-0005:
     * the article category stays empty). Remembered in `shopCategoryNamesImport`; a failure never stops the start.
     */
    private function takeOverCategoryNames(LegacyShopTermsImport $terms): void
    {
        $settings = new Settings;
        if ($settings->isStored('shopCategoryNamesImport') || ! $settings->isStored('shopTermsImport')) {
            return;
        }
        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('stock_items')) {
                return;
            }
            $counts = $terms->categoryNames($legacy, $legacy->mainTenantId());
            $counts['seo'] = $terms->seoFields($legacy, $legacy->mainTenantId())['filled'];
        } catch (Throwable $exception) {
            $this->warn('Oude webshopcategorieën overnemen mislukt: '.Takeover::failed('webshop', $exception));

            return;
        }
        $settings->set('shopCategoryNamesImport', ['at' => now()->toIso8601String(), ...$counts]);
        $this->info('Oude webshopcategorieën overgenomen (alleen voor de weergave): '.json_encode($counts));
    }

    private function takeOver(LegacyOrderImporter $importer, bool $auto): int
    {
        $legacy = LegacySchema::fromConfig();
        if (! $legacy->has('web_orders')) {
            $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

            return self::SUCCESS;
        }

        $slug = $this->option('organisatie');
        $dryRun = ! $auto && (bool) $this->option('dry-run');
        try {
            $counts = $importer->run($legacy, $legacy->mainTenantId(is_string($slug) && $slug !== '' ? $slug : null), $dryRun);
        } catch (Throwable $exception) {
            if ($auto) {
                throw $exception;
            }
            $this->error('Overnemen mislukt: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($auto) {
            Takeover::succeeded('webshop');
            (new Settings)->set('webshopImport', ['at' => now()->toIso8601String(), ...$counts]);
        }
        if ($dryRun) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        }
        if ($counts['number_clashes'] > 0 || $counts['orders_unreadable'] > 0) {
            $this->warn(sprintf(
                $dryRun
                    ? '%d bestelling(en) zouden niet worden overgenomen (nummer bestaat al of onleesbaar); %d voorraadreservering(en) zouden worden vrijgegeven.'
                    : '%d bestelling(en) niet overgenomen (nummer bestaat al of onleesbaar); hun voorraadreserveringen zijn vrijgegeven (%d).',
                $counts['number_clashes'] + $counts['orders_unreadable'],
                $counts['reservations_released'],
            ));
        }
        if ($counts['lines_unlinked'] > 0) {
            $this->line('Regels zonder artikel behouden hun code en naam; draai dit commando opnieuw na het overnemen van de artikelen om ze te koppelen.');
        }

        return self::SUCCESS;
    }
}
