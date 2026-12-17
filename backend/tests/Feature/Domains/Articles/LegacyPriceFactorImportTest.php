<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Articles\LegacyPriceFactorImport;
use App\Domains\Articles\PriceSettings;
use App\Domains\Audit\AuditEntry;
use App\Domains\Settings\Legacy\LegacyMenuCategories;
use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Settings\Settings;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\CategoryDiscount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * The old setting `priceFactors` goes into the price settings once, only where nothing is set yet (ADR 0110).
 */
final class LegacyPriceFactorImportTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function old(string $supplierId, array $extra = []): array
    {
        return [
            'defaultFactor' => 1.8,
            'rounding' => ['mode' => 'x.95', 'direction' => 'omhoog'],
            'categories' => [['categorySlug' => 'sproeiers', 'factor' => 2.5], ['categorySlug' => 'bestaat-niet', 'factor' => 3]],
            'suppliers' => [['supplierId' => $supplierId, 'factor' => 1.5], ['supplierId' => '0193a1c2-0000-7000-8000-00000000ffff', 'factor' => 2]],
            ...$extra,
        ];
    }

    public function test_the_old_factors_are_taken_over_and_the_prices_wait_as_proposals(): void
    {
        $category = $this->category('Beregening', 'Sproeiers');
        $supplier = $this->supplier('Bosta');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'P', 'price_mode' => 'factor', 'cost_price_cents' => 1000, 'category_id' => $category->id])));

        $counts = app(LegacyPriceFactorImport::class)->run($this->old($supplier->id), LegacyMenuCategories::withMenu([]));

        $this->assertSame(['default' => 1, 'rounding' => 1, 'suppliers' => 1, 'suppliers_skipped' => 1, 'categories' => 1, 'categories_skipped' => 1, 'already_set' => 0, 'repriced' => 0], $counts);
        $settings = PriceSettings::current();
        $this->assertSame('1.8000', $settings->default_factor);
        $this->assertSame('x.95', $settings->rounding_mode);
        $this->assertSame('omhoog', $settings->rounding_direction);
        $this->assertSame('2.5000', Category::query()->findOrFail($category->id)->price_factor);
        $this->assertSame('1.5000', Supplier::query()->findOrFail($supplier->id)->price_factor);
        // 1000 cents x 2.5 = 2500, up to ,95: a proposal, the sale price stays until Overnemen (Melding: TAK-0165).
        $this->assertSame(1995, Article::query()->findOrFail($id)->sale_price_cents);
        $this->getJson("/api/articles/{$id}")->assertOk()->assertJsonPath('price.proposal.proposed_cents', 2595);
        $this->assertTrue(AuditEntry::query()->where('event', 'articles.price_settings_imported')->exists());
    }

    public function test_a_category_is_found_on_the_name_from_the_old_menu(): void
    {
        $category = $this->category('Beregening', 'Sproeiers en rotators');
        $supplier = $this->supplier('Bosta');

        $counts = app(LegacyPriceFactorImport::class)->run($this->old($supplier->id, ['categories' => [['categorySlug' => 'sproei-en-rotor', 'factor' => 2]]]), LegacyMenuCategories::withMenu(['sproei-en-rotor' => 'Sproeiers en rotators']));

        $this->assertSame(1, $counts['categories']);
        $this->assertSame('2.0000', Category::query()->findOrFail($category->id)->price_factor);
    }

    public function test_what_is_set_here_stays(): void
    {
        $category = $this->category('Beregening', 'Sproeiers', '4.0000');
        $supplier = $this->supplier('Bosta', '3.0000');
        PriceSettings::current()->fill(['default_factor' => '2.0000', 'rounding_mode' => '0.50'])->save();

        $counts = app(LegacyPriceFactorImport::class)->run($this->old($supplier->id), LegacyMenuCategories::withMenu([]));

        $this->assertSame(3, $counts['already_set']);
        $this->assertSame(0, $counts['rounding']);
        $this->assertSame('2.0000', PriceSettings::current()->default_factor);
        $this->assertSame('0.50', PriceSettings::current()->rounding_mode);
        $this->assertSame('4.0000', Category::query()->findOrFail($category->id)->price_factor);
        $this->assertSame('3.0000', Supplier::query()->findOrFail($supplier->id)->price_factor);
    }

    public function test_a_factor_out_of_range_is_ignored_and_a_dry_run_changes_nothing(): void
    {
        $supplier = $this->supplier('Bosta');

        $counts = app(LegacyPriceFactorImport::class)->run($this->old($supplier->id, ['defaultFactor' => 80]), LegacyMenuCategories::withMenu([]), true);

        $this->assertSame(0, $counts['default']);
        $this->assertSame(1, $counts['suppliers']);
        $this->assertNull(Supplier::query()->findOrFail($supplier->id)->price_factor);
        $this->assertNull(PriceSettings::current()->default_factor);
    }

    public function test_the_start_step_takes_it_over_once_and_waits_for_the_archive(): void
    {
        $supplier = $this->supplier('Bosta');
        $settings = new Settings;

        // Without the archive of the settings step nothing happens and nothing is remembered.
        Artisan::call('artikelen:import-oud', ['--auto' => true]);
        $this->assertFalse((new Settings)->isStored('priceFactorsImport'));

        $settings->set(ParkedSettings::KEY, ['at' => now()->toIso8601String(), 'values' => ['priceFactors' => $this->old($supplier->id)], 'secrets' => []]);
        $settings->set('articlesImport', ['at' => now()->toIso8601String()]);
        Artisan::call('artikelen:import-oud', ['--auto' => true]);

        $this->assertTrue((new Settings)->isStored('priceFactorsImport'));
        $this->assertSame('1.5000', Supplier::query()->findOrFail($supplier->id)->price_factor);

        Supplier::query()->whereKey($supplier->id)->update(['price_factor' => null]);
        Artisan::call('artikelen:import-oud', ['--auto' => true]);
        $this->assertNull(Supplier::query()->findOrFail($supplier->id)->price_factor);
    }

    public function test_a_slug_of_the_default_menu_finds_its_category_by_name(): void
    {
        // TAK-0098 repro: without a published old menu the default tree applied; its slug is not the slug of the name.
        $category = $this->category('Beregening', 'Druppelslangen & toebehoren');
        $supplier = $this->supplier('Bosta');

        $counts = app(LegacyPriceFactorImport::class)->run($this->old($supplier->id, ['categories' => [['categorySlug' => 'druppelslang-toebehoren', 'factor' => 2]]]), LegacyMenuCategories::load());

        $this->assertSame(1, $counts['categories']);
        $this->assertSame('2.0000', Category::query()->findOrFail($category->id)->price_factor);
    }

    public function test_a_start_that_missed_categories_tries_them_once_more(): void
    {
        $category = $this->category('Beregening', 'Druppelslangen & toebehoren');
        $supplier = $this->supplier('Bosta');
        $settings = new Settings;
        $settings->set(ParkedSettings::KEY, ['at' => now()->toIso8601String(), 'values' => ['priceFactors' => $this->old($supplier->id, ['categories' => [['categorySlug' => 'druppelslang-toebehoren', 'factor' => 2]]])], 'secrets' => []]);
        $settings->set('articlesImport', ['at' => now()->toIso8601String()]);
        // As the first run on live left it: the supplier came along, the category not.
        $settings->set('priceFactorsImport', ['at' => now()->toIso8601String(), 'suppliers' => 1, 'categories' => 0, 'categories_skipped' => 1]);

        Artisan::call('artikelen:import-oud', ['--auto' => true]);

        $this->assertSame('2.0000', Category::query()->findOrFail($category->id)->price_factor);
        $this->assertNull(Supplier::query()->findOrFail($supplier->id)->price_factor, 'only the categories are tried again');
        $stored = (new Settings)->array('priceFactorsImport');
        $this->assertSame(0, $stored['categories_skipped'] ?? null);
        $this->assertArrayHasKey('categories_retried_at', $stored);

        Category::query()->whereKey($category->id)->update(['price_factor' => null]);
        Artisan::call('artikelen:import-oud', ['--auto' => true]);
        $this->assertNull(Category::query()->findOrFail($category->id)->price_factor, 'the retry runs once');
    }

    public function test_business_discounts_and_delivery_rules_come_along_after_the_categories(): void
    {
        $dripline = $this->category('Beregening', 'Druppelslangen & toebehoren');
        $settings = new Settings;
        $settings->set(ParkedSettings::KEY, ['at' => now()->toIso8601String(), 'values' => [
            'categoryDiscounts' => ['rules' => [['categorySlug' => 'druppelslang-toebehoren', 'discountPct' => 10], ['categorySlug' => 'bestaat-niet', 'discountPct' => 5]]],
            'deliveryRules' => ['categories' => [['categorySlug' => 'druppelslang-toebehoren', 'rules' => [['method' => 'pallet', 'minQty' => 1]]]]],
        ], 'secrets' => []]);
        $settings->set('articlesImport', ['at' => now()->toIso8601String()]);

        Artisan::call('artikelen:import-oud', ['--auto' => true]);

        $this->assertSame([$dripline->id => 1000], CategoryDiscount::byCategory());
        $delivery = (new Settings)->array('deliveryRules')['categories'] ?? null;
        $this->assertIsArray($delivery);
        $this->assertIsArray($delivery[0] ?? null);
        $this->assertSame($dripline->id, $delivery[0]['category_id'] ?? null);
        $stored = (new Settings)->array('categoryRulesImport');
        $this->assertSame(['bestaat-niet'], $stored['discounts_skipped'] ?? null);

        // Once: a discount changed or removed here is not brought back.
        CategoryDiscount::query()->delete();
        Artisan::call('artikelen:import-oud', ['--auto' => true]);
        $this->assertSame([], CategoryDiscount::byCategory());
    }
}
