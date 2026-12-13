<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Articles\LegacyCategoryPlacement;
use App\Domains\Settings\Settings;
use App\Support\Legacy\LegacySchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Old articles without an own category get one from their old shop category (WooCommerce product or "Webshopcategorie"). */
final class LegacyCategoryPlacementTest extends TestCase
{
    use ArticleTestHelpers;
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string FROM_PRODUCT = '0193a1c2-7d4e-7f00-8a00-00000000a001';

    private const string FROM_FIELD = '0193a1c2-7d4e-7f00-8a00-00000000a002';

    private const string DEEP_MENU = '0193a1c2-7d4e-7f00-8a00-00000000a003';

    private const string UNKNOWN = '0193a1c2-7d4e-7f00-8a00-00000000a004';

    private const string NO_NAMES = '0193a1c2-7d4e-7f00-8a00-00000000a005';

    private const string HAS_CATEGORY = '0193a1c2-7d4e-7f00-8a00-00000000a006';

    private const string PRODUCT = '0193a1c2-7d4e-7f00-8a00-0000000000p1';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::statement('create schema oude_app_test');
        DB::statement('create table oude_app_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz)');
        DB::statement('create table oude_app_test.shop_products (id text, tenant_id uuid, categories text)');
        DB::statement('create table oude_app_test.stock_items (id uuid primary key, tenant_id uuid, shop_product_id text, shop_categories text)');
        DB::statement('create table oude_app_test.shop_content (tenant_id uuid, key text, draft text, published text)');
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        DB::table('oude_app_test.shop_content')->insert(['tenant_id' => self::OLD_TENANT, 'key' => 'menu', 'published' => json_encode([
            ['name' => 'Beregening', 'children' => [['name' => 'Druppelslang', 'children' => [['name' => 'Drukgereguleerd']]]]],
        ])]);
        DB::table('oude_app_test.shop_products')->insert(['id' => self::PRODUCT, 'tenant_id' => self::OLD_TENANT, 'categories' => '["Beregening","Sproeiers"]']);
        $this->old(self::FROM_PRODUCT, self::PRODUCT, '["Pompen"]');
        $this->old(self::FROM_FIELD, null, '["pompen"]');
        $this->old(self::DEEP_MENU, null, '["Drukgereguleerd"]');
        $this->old(self::UNKNOWN, null, '["Bestaat niet"]');
        $this->old(self::NO_NAMES, null, null);
        $this->old(self::HAS_CATEGORY, null, '["Pompen"]');

        $sprinklers = $this->category('Beregening', 'Sproeiers');
        $drip = new Category;
        $drip->forceFill(['name' => 'Druppelslang', 'level' => 2, 'parent_id' => $sprinklers->parent_id])->save();
        $pumps = $this->category('Pomp en techniek', 'Pompen');
        foreach ([self::FROM_PRODUCT, self::FROM_FIELD, self::DEEP_MENU, self::UNKNOWN, self::NO_NAMES, self::HAS_CATEGORY] as $index => $id) {
            (new Article)->forceFill(['id' => $id, 'code' => 'ART.'.$index, 'name' => 'Artikel '.$index, 'unit' => 'st', 'vat_rate' => 21, 'sale_price_cents' => 100,
                'category_id' => $id === self::HAS_CATEGORY ? $sprinklers->id : null])->save();
        }
        $this->ids = ['sprinklers' => $sprinklers->id, 'drip' => $drip->id, 'pumps' => $pumps->id];
    }

    /** @var array<string, string> */
    private array $ids = [];

    private function old(string $id, ?string $product, ?string $names): void
    {
        DB::table('oude_app_test.stock_items')->insert(['id' => $id, 'tenant_id' => self::OLD_TENANT, 'shop_product_id' => $product, 'shop_categories' => $names]);
    }

    private function categoryOf(string $id): ?string
    {
        $value = Article::query()->whereKey($id)->value('category_id');

        return is_string($value) ? $value : null;
    }

    public function test_articles_get_the_category_of_their_old_shop_category(): void
    {
        $counts = app(LegacyCategoryPlacement::class)->run(LegacySchema::fromConfig(), self::OLD_TENANT);

        $this->assertSame(['placed' => 3, 'unmatched' => 1, 'without_names' => 1], $counts);
        // The linked product goes before the old field.
        $this->assertSame($this->ids['sprinklers'], $this->categoryOf(self::FROM_PRODUCT));
        $this->assertSame($this->ids['pumps'], $this->categoryOf(self::FROM_FIELD));
        // A third-level menu name finds its second-level ancestor.
        $this->assertSame($this->ids['drip'], $this->categoryOf(self::DEEP_MENU));
        $this->assertNull($this->categoryOf(self::UNKNOWN));
        $this->assertNull($this->categoryOf(self::NO_NAMES));
        $this->assertSame($this->ids['sprinklers'], $this->categoryOf(self::HAS_CATEGORY));
    }

    public function test_the_first_start_places_them_once(): void
    {
        (new Settings)->set('articlesImport', ['at' => now()->toIso8601String()]);
        $this->artisan('artikelen:import-oud', ['--auto' => true]);

        $this->assertSame($this->ids['pumps'], $this->categoryOf(self::FROM_FIELD));
    }
}
