<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Several pictures per article in the shop (Melding: TAK-0634): the main one first everywhere, all of them on the product
 * page, and a variant without its own pictures follows its main product live.
 */
final class ArticleImagesShopTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase, WebshopOn, WebshopTestHelpers;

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

    private function picture(Article $article, string $letter, int $position): ArticleImage
    {
        $image = new ArticleImage;
        $image->forceFill(['article_id' => $article->id, 'name' => $letter, 'mime' => 'image/png', 'width' => 1, 'height' => 1, 'size_bytes' => 1, 'content_hash' => str_repeat($letter, 64), 'data' => 'x', 'position' => $position])->save();

        return $image;
    }

    private static function address(Article $article, string $letter): string
    {
        return 'own:'.$article->id.'.'.str_repeat($letter, 16);
    }

    /** @return array<mixed> the model of the page */
    private function model(string $uri): array
    {
        Cache::store('file')->flush();
        app()->forgetInstance(ShopModelSource::class);
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $response = $this->app->handle(new Request($query, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9']));
        TestResponse::fromBaseResponse($response)->assertOk();
        $model = null;
        Http::assertSent(static function (ClientRequest $request) use (&$model): bool {
            $model = data_get($request->data(), 'props.model') ?? $model;

            return true;
        });
        $this->assertIsArray($model);

        return $model;
    }

    public function test_the_main_picture_comes_first_on_the_card_and_the_product_page_and_the_page_shows_them_all(): void
    {
        $category = $this->category('Proefdelen', $this->category('Proefgroep'));
        $article = $this->shopArticle('POMP-1', 1000, ['name' => 'Pomp', 'category_id' => $category->id]);
        $this->picture($article, 'a', 0);

        $page = $this->model('/product/pomp-pomp-1/');
        $this->assertSame(self::address($article, 'a'), $page['image']);
        $this->assertArrayNotHasKey('images', $page);

        $this->picture($article, 'b', 1);
        $third = $this->picture($article, 'c', 2);
        $page = $this->model('/product/pomp-pomp-1/');
        $this->assertSame([self::address($article, 'a'), self::address($article, 'b'), self::address($article, 'c')], $page['images']);

        $third->forceFill(['position' => -1])->save();
        $page = $this->model('/product/pomp-pomp-1/');
        $this->assertSame(self::address($article, 'c'), $page['image']);
        $this->assertSame([self::address($article, 'c'), self::address($article, 'a'), self::address($article, 'b')], $page['images']);
        $this->assertStringContainsString(self::address($article, 'c'), (string) json_encode($this->model('/zoeken/?q=pomp')));
    }

    public function test_a_variant_without_pictures_follows_its_main_product(): void
    {
        $category = $this->category('Proefdelen', $this->category('Proefgroep'));
        $group = new Article;
        $group->forceFill(['code' => 'SLANG', 'name' => 'Slang', 'unit' => 'st', 'vat_rate' => 21, 'category_id' => $category->id, 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['20', '25']]]])->save();
        $this->shopArticle('SLANG-20', 1000, ['name' => 'Slang 20', 'category_id' => $category->id, 'group_id' => $group->id, 'sub_values' => ['Maat' => '20']]);
        $own = $this->shopArticle('SLANG-25', 1000, ['name' => 'Slang 25', 'category_id' => $category->id, 'group_id' => $group->id, 'sub_values' => ['Maat' => '25']]);
        $this->picture($own, 'd', 0);
        $this->picture($group, 'a', 0);

        $this->assertSame(self::address($group, 'a'), $this->model('/product/slang-slang/?v=SLANG-20')['image']);
        // Later changes of the main product show at once.
        $this->picture($group, 'b', -1);
        $both = [self::address($group, 'b'), self::address($group, 'a')];
        foreach (['/product/slang-slang/?v=SLANG-20', '/product/slang-20-slang-20/'] as $address) {
            $page = $this->model($address);
            $this->assertSame([$both[0], $both], [$page['image'], $page['images']], $address);
        }
        // A variant with its own picture shows that one.
        $page = $this->model('/product/slang-slang/?v=SLANG-25');
        $this->assertSame(self::address($own, 'd'), $page['image']);
        $this->assertArrayNotHasKey('images', $page);
    }

    public function test_the_migration_removes_only_the_copies_of_the_main_product(): void
    {
        $category = $this->category('Proefdelen');
        $group = new Article;
        $group->forceFill(['code' => 'SLANG', 'name' => 'Slang', 'unit' => 'st', 'vat_rate' => 21, 'category_id' => $category->id, 'is_group' => true, 'options' => []])->save();
        $copy = $this->shopArticle('SLANG-20', 1000, ['group_id' => $group->id]);
        $own = $this->shopArticle('SLANG-25', 1000, ['group_id' => $group->id]);
        $loose = $this->shopArticle('LOS', 1000);
        $this->picture($group, 'a', 0);
        $this->picture($copy, 'a', 0);
        $this->picture($own, 'b', 0);
        $this->picture($loose, 'a', 0);

        $migration = require database_path('migrations/0693_allow_several_images_per_article.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up') && method_exists($migration, 'down'));
        $migration->down();
        $migration->up();

        $left = DB::table('article_images')->pluck('article_id')->sort()->values()->all();
        $this->assertSame(collect([$group->id, $own->id, $loose->id])->sort()->values()->all(), $left);
    }
}
