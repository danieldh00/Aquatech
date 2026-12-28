<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\CatalogueFeed;
use App\Domains\Webshop\Content\ShopContent;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The best sellers and the faster content and search of the shop (Melding: TAK-0546).
 */
final class EasierBuyingTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private int $orders = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::store('file')->flush();
    }

    protected function tearDown(): void
    {
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /**
     * @param  array<string, int>  $lines  Quantity by article id.
     * @param  array<string, mixed>  $fields
     */
    private function order(array $lines, array $fields = []): void
    {
        $order = new WebOrder;
        $order->forceFill([
            'number' => 'WEB-2026-'.(++$this->orders), 'customer_group' => 'particulier', 'payment_method' => 'rekening', 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'shipping_method' => 'dpd', 'prices_excl' => false, 'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210, 'status' => WebOrder::NEW, ...$fields,
        ])->save();
        foreach (array_keys($lines) as $position => $articleId) {
            DB::table('web_order_lines')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'web_order_id' => $order->id, 'position' => $position + 1, 'article_id' => $articleId, 'code' => 'C'.$position,
                'base_code' => 'C'.$position, 'name' => 'Regel', 'unit' => 'st', 'qty' => $lines[$articleId], 'stock_per' => 1, 'vat_rate' => 21, 'unit_excl_cents' => 100, 'unit_incl_cents' => 121,
                'line_excl_cents' => 100, 'line_incl_cents' => 121, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @return list<mixed> The codes of the best sellers, best first. */
    private static function bestsellers(): array
    {
        return array_column(ShopCatalogue::build(app(CatalogueFeed::class)->build(), app(ShopPublicContent::class)->published()['tree'])['bestsellers'], 'code');
    }

    public function test_the_best_sellers_are_the_articles_in_the_most_recent_orders(): void
    {
        $this->assertSame([], self::bestsellers());
        $hose = $this->shopArticle('SLANG', 100, ['stock_managed' => false])->id;
        $pump = $this->shopArticle('POMP', 100, ['stock_managed' => false])->id;
        $old = $this->shopArticle('OUD', 100, ['stock_managed' => false])->id;
        $gone = $this->shopArticle('WEG', 100, ['stock_managed' => false])->id;
        // Two orders of a pump beat one order of 500 metres of hose.
        $this->order([$hose => 500, $pump => 1]);
        $this->order([$pump => 1]);
        foreach (range(1, 3) as $ignored) {
            $this->order([$old => 1], ['created_at' => now()->subDays(181)]);
            $this->order([$gone => 1], ['status' => WebOrder::CANCELLED]);
        }
        $this->assertSame(['POMP', 'SLANG'], self::bestsellers());

        // Orders of another organisation do not count.
        $other = Tenant::query()->create(['name' => 'Andere organisatie'])->id;
        DB::table('web_order_lines')->update(['tenant_id' => $other]);
        $this->assertSame([], self::bestsellers());
    }

    public function test_an_artikelgroep_counts_all_its_sub_articles_and_only_ten_in_stock_are_shown(): void
    {
        $article = static fn (int $number, array $extra = []): array => ['id' => 'a'.$number, 'code' => sprintf('A%02d', $number), 'name' => sprintf('Artikel %02d', $number), 'stock' => ['managed' => true, 'available' => 5], ...$extra];
        $articles = array_map($article, range(1, 12));
        $articles[] = $article(20, ['group_id' => 'g']);
        $articles[] = $article(21, ['group_id' => 'g']);
        $articles[] = $article(30, ['stock' => ['managed' => true, 'available' => 0]]);
        $feed = ['articles' => $articles, 'groups' => [['id' => 'g', 'code' => 'GROEP', 'name' => 'Groep']], 'categories' => [],
            'sales' => [...array_fill_keys(array_map(static fn (int $number): string => 'a'.$number, range(1, 12)), 2), 'a7' => 5, 'a20' => 3, 'a21' => 3, 'a30' => 99]];

        $catalogue = ShopCatalogue::build($feed, []);
        $this->assertSame(['GROEP', 'A07', 'A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A08', 'A09'], array_column($catalogue['bestsellers'], 'code'));

        $own = ShopCatalogue::withBusinessPrices($catalogue, ['A07' => ['excl_cents' => 150, 'incl_cents' => 182]]);
        $this->assertSame(1.5, $own['bestsellers'][1]['priceBusiness'] ?? null);
    }

    public function test_the_content_is_cleaned_once_and_follows_a_change_at_once(): void
    {
        $content = app(ShopContent::class);
        $publish = function (string $text) use ($content): void {
            $content->saveDraft(ShopContent::SITE, ['notice' => ['enabled' => true, 'text' => $text, 'color' => 'green']], null);
            $content->publish(ShopContent::SITE, null);
        };
        $this->freezeSecond();
        $publish('Zomeractie');

        // Right after a change nothing is kept: a second change in the same second would not be seen.
        $this->assertSame('Zomeractie', $this->notice());
        $publish('Herfstactie');
        $this->assertSame('Herfstactie', $this->notice());

        $this->travel(5)->seconds();
        $this->assertSame('Herfstactie', $this->notice());
        DB::enableQueryLog();
        $this->assertSame('Herfstactie', $this->notice());
        $queries = array_column(DB::getQueryLog(), 'query');
        $this->assertCount(1, $queries, 'only the version is read');
        $this->assertStringNotContainsString('draft', implode(' ', $queries));

        $publish('Winteractie');
        $this->travel(5)->seconds();
        DB::flushQueryLog();
        $this->assertSame('Winteractie', $this->notice());
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $this->assertCount(2, $queries);
        $this->assertStringNotContainsString('draft', implode(' ', $queries));
        $this->assertStringNotContainsString('previous', implode(' ', $queries));

        // Content of another organisation is not this one's: the default is back.
        DB::table('shop_content')->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->assertNotSame('Winteractie', $this->notice());
    }

    /**
     * The notice bar text of the published content, as a page reads it.
     *
     * @phpstan-impure
     */
    private function notice(): mixed
    {
        return data_get(app(ShopPublicContent::class)->published(), 'site.notice.text');
    }

    public function test_the_search_texts_are_kept_with_the_catalogue(): void
    {
        $this->shopArticle('PE.25', 100, ['name' => 'Tyleenslang 25 mm']);
        $source = app(ShopModelSource::class);
        $products = $source->catalogue()['products'];
        $this->assertIsArray($products);
        $index = app(ShopModelSource::class)->searchIndex();
        $this->assertSame(array_column($products, 'slug'), array_column($index, 'slug'));
        $this->assertSame('tyleenslang 25 mm', $index[0]['productName']);
        $this->assertStringContainsString('pe25', $index[0]['candidates'][0]['haystack']);
    }
}
