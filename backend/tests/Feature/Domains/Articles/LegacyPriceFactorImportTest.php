<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Articles\LegacyPriceFactorImport;
use App\Domains\Articles\PriceSettings;
use App\Domains\Audit\AuditEntry;
use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Settings\Settings;
use App\Domains\Suppliers\Supplier;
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

    public function test_the_old_factors_are_taken_over_and_the_prices_follow(): void
    {
        $category = $this->category('Beregening', 'Sproeiers');
        $supplier = $this->supplier('Bosta');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'P', 'price_mode' => 'factor', 'cost_price_cents' => 1000, 'category_id' => $category->id])));

        $counts = app(LegacyPriceFactorImport::class)->run($this->old($supplier->id), []);

        $this->assertSame(['default' => 1, 'rounding' => 1, 'suppliers' => 1, 'suppliers_skipped' => 1, 'categories' => 1, 'categories_skipped' => 1, 'already_set' => 0, 'repriced' => 1], $counts);
        $settings = PriceSettings::current();
        $this->assertSame('1.8000', $settings->default_factor);
        $this->assertSame('x.95', $settings->rounding_mode);
        $this->assertSame('omhoog', $settings->rounding_direction);
        $this->assertSame('2.5000', Category::query()->findOrFail($category->id)->price_factor);
        $this->assertSame('1.5000', Supplier::query()->findOrFail($supplier->id)->price_factor);
        // 1000 cents x 2.5 = 2500, up to ,95.
        $this->assertSame(2595, Article::query()->findOrFail($id)->sale_price_cents);
        $this->assertTrue(AuditEntry::query()->where('event', 'articles.price_settings_imported')->exists());
    }

    public function test_a_category_is_found_on_the_name_from_the_old_menu(): void
    {
        $category = $this->category('Beregening', 'Sproeiers en rotators');
        $supplier = $this->supplier('Bosta');

        $counts = app(LegacyPriceFactorImport::class)->run($this->old($supplier->id, ['categories' => [['categorySlug' => 'sproei-en-rotor', 'factor' => 2]]]), ['sproei-en-rotor' => 'Sproeiers en rotators']);

        $this->assertSame(1, $counts['categories']);
        $this->assertSame('2.0000', Category::query()->findOrFail($category->id)->price_factor);
    }

    public function test_what_is_set_here_stays(): void
    {
        $category = $this->category('Beregening', 'Sproeiers', '4.0000');
        $supplier = $this->supplier('Bosta', '3.0000');
        PriceSettings::current()->fill(['default_factor' => '2.0000', 'rounding_mode' => '0.50'])->save();

        $counts = app(LegacyPriceFactorImport::class)->run($this->old($supplier->id), []);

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

        $counts = app(LegacyPriceFactorImport::class)->run($this->old($supplier->id, ['defaultFactor' => 80]), [], true);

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
}
