<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Redirects\ShopRedirects;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Shop addresses from before a change (Melding: TAK-0533): a new name or a new code of an article and a new rubriek of a
 * knowledge base article send the visitor on with a 301 instead of a 404.
 */
final class ShopMovedAddressTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::store('file')->flush();
        $this->withoutOldShop();
    }

    protected function tearDown(): void
    {
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /**
     * GET that keeps the trailing slash: the test client trims it from the URI, nginx never does.
     *
     * @return TestResponse<Response>
     */
    private function getRaw(string $uri): TestResponse
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);

        return TestResponse::fromBaseResponse($this->app->handle(new Request($query, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost'])));
    }

    public function test_the_address_from_before_a_new_name_goes_to_the_present_one(): void
    {
        $this->shopArticle('16', 100, ['name' => 'Kort nummer']);
        $article = $this->shopArticle('PE-16', 1000, ['name' => 'Koppeling 16 mm']);
        $this->packaging($article, 'DOOS', 10);

        $this->getRaw('/product/kopeling-16-mm-pe-16/?v=1')->assertStatus(301)->assertHeader('Location', '/product/koppeling-16-mm-pe-16/?v=1');
        $this->getRaw('/product/kopeling-16-mm-pe-16/doos/')->assertStatus(301)->assertHeader('Location', '/product/koppeling-16-mm-pe-16/doos/');
        // The browser asks again next time, so a name that is changed back never loops.
        $this->assertStringContainsString('no-cache', (string) $this->getRaw('/product/kopeling-16-mm-pe-16/')->headers->get('Cache-Control'));
        // An article that left the shop never goes to another one whose code is the end of its own.
        $this->shopArticle('UD.PE.16', 1000, ['name' => 'Weg'], published: false);
        self::answeredHere($this->getRaw('/product/weg-ud-pe-16/'), 404);
        // No code at the end, or a packaging that does not exist: still the 404 page, never a redirect to itself.
        self::answeredHere($this->getRaw('/product/bestaat-niet/'), 404);
        self::answeredHere($this->getRaw('/product/koppeling-16-mm-pe-16/geen/'), 404);
    }

    public function test_the_address_from_before_a_new_code_goes_to_the_present_one(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $group = $this->shopArticle('GROEP', 1000, ['name' => 'Bocht', 'is_group' => true]);
        $single = $this->shopArticle('OUD.16', 1000, ['name' => 'Sproeier']);
        $sub = $this->shopArticle('SUB.OUD', 1000, ['name' => 'Bocht 20', 'group_id' => $group->id]);
        $this->postJson('/api/articles/'.$single->id.'/change-code', ['code' => 'NIEUW-1'])->assertOk();
        $this->postJson('/api/articles/'.$sub->id.'/change-code', ['code' => 'NIEUW-2'])->assertOk();
        app(ShopRedirects::class)->add(ShopRedirects::PRODUCT, 'samengevoegd-x1', ShopRedirects::PRODUCT, 'sproeier-oud-16');

        $this->getRaw('/product/sproeier-oud-16/')->assertStatus(301)->assertHeader('Location', '/product/sproeier-nieuw-1/');
        $this->getRaw('/product/bocht-20-sub-oud/')->assertStatus(301)->assertHeader('Location', '/product/bocht-20-nieuw-2/');
        // The page of an earlier merge goes on to the old address, which now goes on too.
        $this->getRaw('/product/samengevoegd-x1/')->assertStatus(301)->assertHeader('Location', '/product/sproeier-oud-16/');
    }

    public function test_a_knowledge_base_article_in_another_rubriek_is_found_at_its_old_address(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/webshop/content/pages/waterdruk', ['title' => 'Waterdruk', 'type' => 'artikel', 'rubriek' => 'installatiegidsen', 'blocks' => [['type' => 'text', 'html' => '<p>Meten</p>']]])->assertOk();
        $this->postJson('/api/webshop/content/pages/waterdruk/publish')->assertOk();

        self::answeredHere($this->getRaw('/kennisbank/installatiegidsen/waterdruk/'), 200);
        $this->getRaw('/kennisbank/tips/waterdruk/?a=1')->assertStatus(301)->assertHeader('Location', '/kennisbank/installatiegidsen/waterdruk/?a=1');
        self::answeredHere($this->getRaw('/kennisbank/tips/bestaat-niet/'), 404);
    }
}
