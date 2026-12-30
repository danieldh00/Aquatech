<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\PhaseOut;
use App\Domains\Webshop\StockAlerts\StockAlerts;
use App\Domains\Webshop\Storefront\Models\ShopCards;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * A phased-out article in the shop (Melding: TAK-0589): the label next to the stock, no delivery time and no stock alert, and a
 * redirect to its main product or category once it is gone.
 */
final class PhaseOutShopTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::store('file')->flush();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => [], 'body' => '<div id="app"></div>'])]);
        $this->actingAs(User::factory()->admin()->create());
    }

    protected function tearDown(): void
    {
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /** @return TestResponse<Response> */
    private function page(string $uri): TestResponse
    {
        Cache::store('file')->flush();
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);

        return TestResponse::fromBaseResponse($this->app->handle(new Request($query, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost'])));
    }

    /** @return array<mixed> the model of the last page that was drawn */
    private function model(string $uri): array
    {
        $this->page($uri)->assertOk();
        $model = null;
        Http::assertSent(static function (ClientRequest $request) use (&$model): bool {
            $model = data_get($request->data(), 'props.model') ?? $model;

            return true;
        });
        $this->assertIsArray($model);

        return $model;
    }

    /** @param  array<string, mixed>  $fields */
    private function ending(string $code, string $stock, array $fields = []): Article
    {
        $article = $this->shopArticle($code, 1000, ['name' => 'Sproeier', ...$fields]);
        $this->receive($article, $stock, 100);
        $article->forceFill(['phase_out' => true])->save();

        return $article;
    }

    public function test_the_label_stands_next_to_the_stock_and_there_is_no_delivery_time_or_alert(): void
    {
        $article = $this->ending('SPR-1', '12', ['stock_display' => 'nalevering', 'stock_display_days' => 5]);
        $this->packaging($article, 'DOOS', 10);
        $this->packaging($article, 'PALLET', 100);

        $model = $this->model('/product/sproeier-spr-1/');
        $this->assertSame(['12 op voorraad · Uitlopend', '', null], [data_get($model, 'ownStock.text'), $model['leadText'], $model['stockAlert']]);
        $this->assertSame('12 op voorraad · Uitlopend', data_get($model, 'shown.stockLabel.text'));
        $this->assertSame('Op voorraad · Uitlopend', data_get($this->model('/product/sproeier-spr-1/doos/'), 'ownStock.text'));
        $pallet = $this->model('/product/sproeier-spr-1/pallet/');
        $this->assertSame(['Niet op voorraad · Uitlopend', false, ''], [data_get($pallet, 'ownStock.text'), data_get($pallet, 'ownStock.available'), $pallet['leadText']]);
        $this->assertSame(['text' => 'Niet op voorraad · Uitlopend', 'available' => false, 'ownLead' => true], ShopCards::display('uitlopend', null, 0));
    }

    public function test_a_packaging_on_a_product_card_keeps_the_label(): void
    {
        $category = $this->category('Proefdelen', $this->category('Proefgroep'));
        $this->packaging($this->ending('SPR-1', '12', ['category_id' => $category->id]), 'DOOS', 10);
        $this->packaging($this->shopArticle('SPR-2', 1000, ['name' => 'Gewoon', 'category_id' => $category->id]), 'DOOS', 10);

        $labels = [];
        $model = $this->model('/categorie/proefdelen-ff1758/');
        array_walk_recursive($model, static function (mixed $value, int|string $key) use (&$labels): void {
            if ($key === 'stockLabel') {
                $labels[] = $value;
            }
        });
        $this->assertSame(['Op voorraad · Uitlopend'], $labels);
        $this->assertStringContainsString('12 op voorraad · Uitlopend', (string) json_encode($model, JSON_UNESCAPED_UNICODE));
    }

    public function test_the_label_belongs_to_the_chosen_sub_article(): void
    {
        $group = $this->shopArticle('GRP', 1000, ['name' => 'Bocht', 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['20', '25']]]]);
        $this->ending('GRP-20', '4', ['name' => 'Bocht 20', 'group_id' => $group->id, 'sub_values' => ['Maat' => '20']]);
        $normal = $this->shopArticle('GRP-25', 1000, ['name' => 'Bocht 25', 'group_id' => $group->id, 'sub_values' => ['Maat' => '25']]);
        $this->receive($normal, '7', 100);

        $this->assertSame('4 op voorraad · Uitlopend', data_get($this->model('/product/bocht-grp/?v=GRP-20'), 'ownStock.text'));
        $this->assertNull($this->model('/product/bocht-grp/?v=GRP-25')['ownStock']);
    }

    public function test_the_address_of_what_is_gone_goes_to_its_main_product_or_category(): void
    {
        $category = $this->category('Proefdelen', $this->category('Proefgroep'));
        $this->shopArticle('BLIJFT', 1000, ['name' => 'Blijft', 'category_id' => $category->id]);
        $gone = $this->ending('SPR-1', '1', ['category_id' => $category->id]);
        $group = $this->shopArticle('GRP', 1000, ['name' => 'Bocht', 'is_group' => true, 'category_id' => $category->id]);
        $sub = $this->ending('GRP-20', '1', ['name' => 'Bocht 20', 'group_id' => $group->id]);
        $last = $this->shopArticle('GRP-25', 1000, ['name' => 'Bocht 25', 'group_id' => $group->id]);
        $byHand = $this->shopArticle('HAND', 1000, ['name' => 'Hand', 'category_id' => $category->id, 'archived_at' => now()]);
        $this->page('/product/sproeier-spr-1/')->assertOk();

        foreach ([$gone, $sub] as $article) {
            $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'correctie', 'quantity' => '-1', 'note' => 'geteld'])->assertCreated();
        }
        $to = $this->page('/product/sproeier-spr-1/')->assertStatus(301)->headers->get('Location');
        $this->assertStringStartsWith('/categorie/proefdelen', (string) $to);
        self::answeredHere($this->page((string) $to), 200);
        $this->page('/product/bocht-20-grp-20/')->assertStatus(301)->assertHeader('Location', '/product/bocht-grp/');

        $last->forceFill(['phase_out' => true])->save();
        app(PhaseOut::class)->settle();
        $this->page('/product/bocht-grp/')->assertStatus(301)->assertHeader('Location', $to);
        $this->page('/product/bocht-20-grp-20/')->assertStatus(301)->assertHeader('Location', $to);
        self::answeredHere($this->page('/product/'.mb_strtolower($byHand->name.'-'.$byHand->code).'/'), 404);
    }

    public function test_what_staff_blocked_for_sale_stays_blocked(): void
    {
        $group = $this->shopArticle('GRP', 1000, ['name' => 'Bocht', 'is_group' => true, 'stock_display' => 'niet_leverbaar']);
        $own = $this->ending('SPR-1', '10', ['stock_display' => 'niet_leverbaar']);
        $sub = $this->ending('GRP-20', '10', ['name' => 'Bocht 20', 'group_id' => $group->id]);

        $displays = app(ArticleDirectory::class)->stockDisplays([$own->id, $sub->id]);
        $this->assertSame(['niet_leverbaar', 'niet_leverbaar'], [$displays[$own->id]['display'], $displays[$sub->id]['display']]);
        $model = $this->model('/product/sproeier-spr-1/');
        $this->assertSame([false, null], [data_get($model, 'ownStock.available'), $model['stockAlert']]);
        // Without "Uitlopend" it may come back, so the alert stays.
        $own->forceFill(['phase_out' => false])->save();
        $this->assertNotNull($this->model('/product/sproeier-spr-1/')['stockAlert']);
    }

    public function test_nobody_gets_a_mail_about_stock_that_never_returns(): void
    {
        $this->shopArticle('SPR-9', 1000, ['phase_out' => true]);
        $this->assertSame('unknown_article', app(StockAlerts::class)->subscribe('SPR-9', 'jan@example.nl'));
    }
}
