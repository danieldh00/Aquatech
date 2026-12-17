<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleRelated;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\StockAvailability;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * "Past bij" and "Vaak samen besteld" in the shop catalogue (module gerelateerde-artikelen): manual links and orders
 * together, only published articles, nothing when the module is off.
 */
final class ShopRelatedArticlesTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private int $orders = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        Cache::flush();
    }

    /** @param list<string> $articleIds */
    private function order(array $articleIds, string $status = WebOrder::NEW): void
    {
        $this->orders++;
        $order = new WebOrder;
        $order->forceFill([
            'number' => 'WEB-2026-'.str_pad((string) $this->orders, 4, '0', STR_PAD_LEFT), 'customer_group' => 'particulier', 'payment_method' => 'rekening',
            'name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'shipping_method' => 'dpd', 'prices_excl' => false,
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210, 'status' => $status,
        ])->save();
        foreach ($articleIds as $index => $articleId) {
            DB::table('web_order_lines')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'web_order_id' => $order->id, 'position' => $index + 1,
                'article_id' => $articleId, 'code' => 'C'.$index, 'base_code' => 'C'.$index, 'name' => 'Regel', 'unit' => 'st', 'qty' => 1,
                'stock_per' => 1, 'vat_rate' => 21, 'unit_excl_cents' => 100, 'unit_incl_cents' => 121, 'line_excl_cents' => 100,
                'line_incl_cents' => 121, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @return array<string, array<mixed>> the catalogue articles by code */
    private function catalogue(): array
    {
        $articles = (array) $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk()->json('articles');
        $byCode = [];
        foreach ($articles as $article) {
            if (is_array($article) && is_string($article['code'] ?? null)) {
                $byCode[$article['code']] = $article;
            }
        }

        return $byCode;
    }

    private function link(Article $article, Article $related, int $sort): void
    {
        $link = new ArticleRelated;
        $link->forceFill(['article_id' => $article->id, 'related_id' => $related->id, 'sort' => $sort])->save();
    }

    public function test_manual_links_and_orders_together_come_with_the_catalogue(): void
    {
        $pump = $this->shopArticle('PUMP', 5000);
        $hose = $this->shopArticle('HOSE', 1000);
        $hidden = $this->shopArticle('HIDDEN', 500, published: false);
        $tap = $this->shopArticle('TAP', 800);
        $this->link($pump, $hose, 2);
        $this->link($pump, $hidden, 1);
        $this->link($pump, $tap, 0);
        foreach (range(1, 3) as $unused) {
            $this->order([$pump->id, $hose->id, $hidden->id]);
        }
        $this->order([$pump->id, $tap->id]);
        $this->order([$pump->id, $tap->id], WebOrder::CANCELLED);

        $catalogue = $this->catalogue();

        // Chosen order, the unpublished article is left out.
        $this->assertSame([$tap->id, $hose->id], $catalogue['PUMP']['related']);
        // Together in 3 orders: only the pair that reached the minimum, never an unpublished article.
        $this->assertSame([$hose->id], $catalogue['PUMP']['bought_together']);
        $this->assertSame([$pump->id], $catalogue['HOSE']['bought_together']);
        $this->assertSame([], $catalogue['TAP']['bought_together']);
        $this->assertSame([], $catalogue['TAP']['related']);
    }

    public function test_an_article_is_shown_on_the_pages_of_the_articles_it_fits(): void
    {
        $switch = $this->shopArticle('PRESSFLOW', 8000);
        $other = $this->shopArticle('ACCESS', 500);
        $hidden = $this->shopArticle('HIDDEN', 500, published: false);
        $pumpA = $this->shopArticle('PUMP-A', 5000);
        $pumpB = $this->shopArticle('PUMP-B', 6000);
        $this->link($switch, $pumpA, 0);
        $this->link($switch, $pumpB, 1);
        $this->link($other, $pumpA, 0);
        $this->link($hidden, $pumpA, 0);

        $catalogue = $this->catalogue();

        // Alphabetical by name, the unpublished article is left out, the feed field lists only the reverse direction (the article's own list is in 'related').
        $this->assertSame([$other->id, $switch->id], $catalogue['PUMP-A']['fitted_by']);
        $this->assertSame([$switch->id], $catalogue['PUMP-B']['fitted_by']);
        $this->assertSame([], $catalogue['PRESSFLOW']['fitted_by']);
    }

    public function test_a_main_product_with_sub_articles_takes_part_in_both_directions(): void
    {
        $switch = $this->shopArticle('PRESSFLOW', 8000);
        $group = $this->shopArticle('PUMP-GRP', 0, ['is_group' => true], published: false);
        $this->shopArticle('PUMP-230', 5000, ['group_id' => $group->id]);
        $this->link($switch, $group, 0);

        $feed = $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk();
        $related = [];
        foreach ((array) $feed->json('articles') as $article) {
            /** @var array{code: string, related: list<string>} $article */
            $related[$article['code']] = $article['related'];
        }
        $fittedBy = [];
        foreach ((array) $feed->json('groups') as $groupRow) {
            /** @var array{code: string, fitted_by: list<string>} $groupRow */
            $fittedBy[$groupRow['code']] = $groupRow['fitted_by'];
        }

        // The link to the main product stays (it counts as published through its sub-article), and the main product's own entry shows what fits it.
        $this->assertSame([$group->id], $related['PRESSFLOW']);
        $this->assertSame([$switch->id], $fittedBy['PUMP-GRP']);
    }

    public function test_the_feed_carries_the_order_of_the_sub_articles(): void
    {
        $group = $this->shopArticle('CABLE-GRP', 0, ['is_group' => true], published: false);
        $this->shopArticle('CABLE-30', 3000, ['group_id' => $group->id, 'sub_sort' => 1]);
        $this->shopArticle('CABLE-10', 1000, ['group_id' => $group->id, 'sub_sort' => 2]);
        $this->shopArticle('CABLE-LOOSE', 500);

        $catalogue = $this->catalogue();

        $this->assertSame(1, $catalogue['CABLE-30']['sub_sort']);
        $this->assertSame(2, $catalogue['CABLE-10']['sub_sort']);
        $this->assertSame(0, $catalogue['CABLE-LOOSE']['sub_sort']);
    }

    public function test_nothing_comes_along_when_the_module_is_off(): void
    {
        $pump = $this->shopArticle('PUMP', 5000);
        $hose = $this->shopArticle('HOSE', 1000);
        $this->link($pump, $hose, 0);
        foreach (range(1, 3) as $unused) {
            $this->order([$pump->id, $hose->id]);
        }
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'gerelateerde-artikelen' => false]);

        $catalogue = $this->catalogue();

        $this->assertSame([], $catalogue['PUMP']['related']);
        $this->assertSame([], $catalogue['PUMP']['fitted_by']);
        $this->assertSame([], $catalogue['PUMP']['bought_together']);
    }
}
