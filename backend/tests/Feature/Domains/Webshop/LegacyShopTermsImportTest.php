<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\CatalogueFeed;
use App\Domains\Webshop\LegacyShopTermsImport;
use App\Domains\Webshop\Promo;
use App\Domains\Webshop\ShopArticleTerms;
use App\Support\Legacy\LegacySchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** The take-over of which old articles were in the shop, with their price change and wholesale terms (fake old schema). */
final class LegacyShopTermsImportTest extends TestCase
{
    use RefreshDatabase;
    use WebshopTestHelpers;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string IN_SHOP = '0193a1c2-7d4e-7f00-8a00-00000000a001';

    private const string NOT_SYNCED = '0193a1c2-7d4e-7f00-8a00-00000000a002';

    private const string ARCHIVED = '0193a1c2-7d4e-7f00-8a00-00000000a003';

    private const string GROUP = '0193a1c2-7d4e-7f00-8a00-00000000a004';

    private const string NO_PRICE = '0193a1c2-7d4e-7f00-8a00-00000000a005';

    private const string ODD = '0193a1c2-7d4e-7f00-8a00-00000000a006';

    private const string ONLY_OLD = '0193a1c2-7d4e-7f00-8a00-00000000a007';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::statement('create schema oude_app_test');
        DB::statement('create table oude_app_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz)');
        DB::statement('create table oude_app_test.stock_items (id uuid primary key, tenant_id uuid, is_group integer, archived integer, sale_price numeric(12,2),
            shop_sync integer, order_pack_size integer, order_min_qty integer, price_tiers text, promo_kind text, promo_value numeric(12,2), promo_from text, promo_until text,
            shop_product_id text, shop_categories text, brand text, seo_title text, seo_description text)');
        DB::statement('create table oude_app_test.shop_products (id text, tenant_id uuid, categories text)');
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);

        $this->old(self::IN_SHOP, ['shop_sync' => 1, 'sale_price' => 12.5, 'order_pack_size' => 10, 'order_min_qty' => 20,
            'price_tiers' => json_encode([['minQty' => 50, 'discountPct' => 10], ['minQty' => 10, 'discountPct' => 5]]),
            'promo_kind' => 'pct', 'promo_value' => -15, 'promo_from' => '2026-12-01', 'promo_until' => '2026-12-31']);
        $this->old(self::NOT_SYNCED, ['shop_sync' => 0, 'sale_price' => 3]);
        $this->old(self::ARCHIVED, ['shop_sync' => 1, 'sale_price' => 3, 'archived' => 1]);
        $this->old(self::GROUP, ['is_group' => 1, 'shop_sync' => 0]);
        $this->old(self::NO_PRICE, ['shop_sync' => 1, 'sale_price' => null]);
        $this->old(self::ODD, ['shop_sync' => 1, 'sale_price' => 1, 'order_pack_size' => 0, 'price_tiers' => '[{"minQty":1,"discountPct":5}]',
            'promo_kind' => 'pct', 'promo_value' => -100]);
        $this->old(self::ONLY_OLD, ['shop_sync' => 1, 'sale_price' => 1]);

        foreach ([self::IN_SHOP, self::NOT_SYNCED, self::ARCHIVED, self::GROUP, self::NO_PRICE, self::ODD] as $index => $id) {
            (new Article)->forceFill(['id' => $id, 'code' => 'ART.'.$index, 'name' => 'Artikel '.$index, 'unit' => 'st', 'vat_rate' => 21,
                'sale_price_cents' => 100, 'is_group' => $id === self::GROUP])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function old(string $id, array $values): void
    {
        DB::table('oude_app_test.stock_items')->insert(['id' => $id, 'tenant_id' => self::OLD_TENANT, 'is_group' => 0, 'archived' => 0, ...$values]);
    }

    private function firstStart(): void
    {
        $command = $this->artisan('webshop:import-oud', ['--auto' => true]);
        assert($command instanceof PendingCommand);
        $command->assertSuccessful()->run();
    }

    private function terms(string $articleId): ShopArticleTerms
    {
        return ShopArticleTerms::query()->where('article_id', $articleId)->firstOrFail();
    }

    public function test_shop_articles_are_published_with_their_terms(): void
    {
        $counts = app(LegacyShopTermsImport::class)->run(LegacySchema::fromConfig(), self::OLD_TENANT);

        $this->assertSame(['published' => 3, 'hidden' => 3, 'existing' => 0, 'promos' => 1, 'promos_dropped' => 1, 'tiers_dropped' => 1], $counts);
        $inShop = $this->terms(self::IN_SHOP);
        $this->assertTrue($inShop->published);
        $this->assertSame(Promo::KIND_PCT, $inShop->promo_kind);
        $this->assertSame(-1500, $inShop->promo_value);
        $this->assertSame('2026-12-01', $inShop->promo_from?->toDateString());
        $this->assertSame('2026-12-31', $inShop->promo_until?->toDateString());
        $this->assertSame(10, $inShop->pack_size);
        $this->assertSame(20, $inShop->min_qty);
        $this->assertSame([['min_qty' => 10, 'discount_bp' => 500], ['min_qty' => 50, 'discount_bp' => 1000]], $inShop->price_tiers);
        $this->assertTrue($this->terms(self::GROUP)->published);
        $this->assertFalse($this->terms(self::NOT_SYNCED)->published);
        $this->assertFalse($this->terms(self::ARCHIVED)->published);
        $this->assertFalse($this->terms(self::NO_PRICE)->published);
        $odd = $this->terms(self::ODD);
        $this->assertTrue($odd->published);
        $this->assertNull($odd->promo_kind);
        $this->assertSame(1, $odd->pack_size);
        $this->assertSame([], $odd->price_tiers);
        $this->assertFalse(ShopArticleTerms::query()->where('article_id', self::ONLY_OLD)->exists());
    }

    public function test_old_shop_category_names_are_kept_for_display_only(): void
    {
        DB::table('oude_app_test.shop_products')->insert(['id' => 'wc-1', 'tenant_id' => self::OLD_TENANT, 'categories' => '["Beregening"," Sproeiers ","Sproeiers"]']);
        DB::table('oude_app_test.stock_items')->where('id', self::IN_SHOP)->update(['shop_product_id' => 'wc-1', 'shop_categories' => '["Veld"]']);
        DB::table('oude_app_test.stock_items')->where('id', self::GROUP)->update(['shop_categories' => '["Pompen"]']);
        $import = app(LegacyShopTermsImport::class);
        $import->run(LegacySchema::fromConfig(), self::OLD_TENANT);

        $counts = $import->categoryNames(LegacySchema::fromConfig(), self::OLD_TENANT);

        $this->assertSame(['named' => 2, 'without_names' => 4], $counts);
        // The linked product goes before the old field; the article category stays empty.
        $this->assertSame(['Beregening', 'Sproeiers'], $this->terms(self::IN_SHOP)->legacy_category_names);
        $this->assertSame(['Pompen'], $this->terms(self::GROUP)->legacy_category_names);
        $this->assertNull(Article::query()->whereKey(self::IN_SHOP)->value('category_id'));
        $this->assertNull($this->terms(self::NOT_SYNCED)->legacy_category_names);

        $feed = collect(app(CatalogueFeed::class)->build()['articles'])->keyBy('id');
        $this->assertSame(['Beregening', 'Sproeiers'], $feed[self::IN_SHOP]['legacy_category_names']);
        $this->assertSame([], $feed[self::ODD]['legacy_category_names']);
    }

    public function test_brand_and_search_texts_are_taken_over_once(): void
    {
        DB::table('oude_app_test.stock_items')->where('id', self::IN_SHOP)->update(['brand' => ' Hunter ', 'seo_title' => str_repeat('t', 90), 'seo_description' => 'Een sproeier']);
        DB::table('oude_app_test.stock_items')->where('id', self::GROUP)->update(['brand' => 'Rain Bird']);
        $import = app(LegacyShopTermsImport::class);
        $import->run(LegacySchema::fromConfig(), self::OLD_TENANT);
        $this->terms(self::GROUP)->forceFill(['seo_title' => 'Hier ingevuld'])->save();

        $this->assertSame(['filled' => 1], $import->seoFields(LegacySchema::fromConfig(), self::OLD_TENANT));

        $inShop = $this->terms(self::IN_SHOP);
        $this->assertSame('Hunter', $inShop->brand);
        $this->assertSame(70, mb_strlen((string) $inShop->seo_title));
        $this->assertSame('Een sproeier', $inShop->seo_description);
        // A value set in this app is never overwritten.
        $this->assertNull($this->terms(self::GROUP)->brand);
        $this->assertSame(['filled' => 0], $import->seoFields(LegacySchema::fromConfig(), self::OLD_TENANT));
    }

    public function test_terms_set_here_are_never_overwritten(): void
    {
        (new ShopArticleTerms)->forceFill(['article_id' => self::IN_SHOP, 'published' => false])->save();

        $counts = app(LegacyShopTermsImport::class)->run(LegacySchema::fromConfig(), self::OLD_TENANT);

        $this->assertSame(1, $counts['existing']);
        $this->assertFalse($this->terms(self::IN_SHOP)->published);
    }

    public function test_the_first_start_takes_the_terms_over_once(): void
    {
        $this->firstStart();

        $this->assertTrue($this->terms(self::IN_SHOP)->published);
        $this->assertSame(3, (new Settings)->array('shopTermsImport')['published'] ?? null);
        $this->assertTrue((new Settings)->isStored('shopCategoryNamesImport'));

        ShopArticleTerms::query()->where('article_id', self::IN_SHOP)->update(['published' => false]);
        $this->firstStart();
        $this->assertFalse($this->terms(self::IN_SHOP)->published);
    }
}
