<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\ShopSession;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Content\ShopImages;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\SeoSettings;
use App\Domains\Webshop\StockAvailability;
use App\Domains\Webshop\Storefront\Routes\ShopFileController;
use App\Domains\Webshop\Storefront\Routes\ShopGate;
use App\Domains\Webshop\Storefront\Routes\ShopLookupController;
use App\Domains\Webshop\Storefront\Routes\ShopUtilityController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The files and small routes of the shop that moved from the old storefront to Laravel (Melding: TAK-0184): pictures
 * from Beheer (/media/), article pictures (/artikelfoto/), public article PDFs (/artikel-pdf/), the VAT display switch
 * (/btw/<keuze>/), signing out (POST /uitloggen/) and robots.txt. Every expectation is the answer of the old storefront
 * in API mode (storefront.js, api-media.js, api-shop-content.js, vat-display.js, api-shop-accounts.js, seo.js).
 */
final class ShopFileRoutesTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    /** The shop CSP every storefront answer carried. */
    private const string CSP = "default-src 'none'; script-src 'self'; connect-src 'self'; style-src 'self'; img-src 'self' https:; font-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        RateLimiter::clear('shop-route:winkel:203.0.113.9');
        // The shop keeps its catalogue 30 seconds in the file cache: every test starts with its own articles.
        Cache::store('file')->flush();
    }

    /**
     * A request as nginx passes it: the raw address, the visitor's address and optional headers.
     *
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    private function shop(string $method, string $uri, array $server = []): TestResponse
    {
        $server = [
            'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY),
            'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9',
            ...$server,
        ];

        return TestResponse::fromBaseResponse($this->app->handle(new Request([], [], [], [], [], $server)));
    }

    /**
     * An article in the shop with a picture and a public PDF; gives the article, the picture id and the PDF id.
     *
     * @return array{0: Article, 1: string, 2: string}
     */
    private function articleWithMedia(string $pdfName = 'blad.pdf'): array
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $media = app(ArticleMedia::class);
        $this->assertNull($media->addImage($article, (string) base64_decode(self::PNG, true), 'foto.png'));
        $this->assertNull($media->addDocument($article, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n", $pdfName));
        $document = ArticleDocument::query()->where('article_id', $article->id)->value('id');
        $this->assertIsString($document);
        ArticleDocument::query()->whereKey($document)->update(['public' => true]);
        $hash = DB::table('article_images')->where('article_id', $article->id)->value('content_hash');
        $this->assertIsString($hash);

        return [$article, $article->id.'.'.substr($hash, 0, 16), $article->id.'.'.$document];
    }

    /**
     * The one cookie the answer sets, as name => [value, max-age, path, http-only, secure, same-site]. Symfony writes the
     * header in its own form (an expires date next to Max-Age, lower-case attributes, "deleted" for a cleared value);
     * the browser treats that the same as the storefront's header.
     *
     * @param  TestResponse<Response>  $response
     * @return array<string, array{0: string|null, 1: int, 2: string, 3: bool, 4: bool, 5: string|null}>
     */
    private static function cookiesOf(TestResponse $response): array
    {
        $cookies = [];
        foreach ($response->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = [$cookie->getValue(), $cookie->getMaxAge(), $cookie->getPath(), $cookie->isHttpOnly(), $cookie->isSecure(), $cookie->getSameSite()];
        }

        return $cookies;
    }

    /**
     * The headers of the old server and its storefront router.
     *
     * @param  TestResponse<Response>  $response
     */
    private static function assertShopHeaders(TestResponse $response): void
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
    }

    public function test_article_picture_with_its_hash_is_served_for_a_year(): void
    {
        [, $picture] = $this->articleWithMedia();

        $full = $this->shop('GET', '/artikelfoto/'.$picture)->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public')
            ->assertHeader('Content-Security-Policy', self::CSP);
        self::assertShopHeaders($full);
        $this->assertSame(base64_decode(self::PNG, true), $full->getContent());
    }

    /** Melding: TAK-0634. */
    public function test_every_picture_of_an_article_has_its_own_address(): void
    {
        [$article, $picture] = $this->articleWithMedia();
        (new ArticleImage)->forceFill(['article_id' => $article->id, 'name' => 'twee', 'mime' => 'image/jpeg', 'width' => 1, 'height' => 1, 'size_bytes' => 4, 'content_hash' => str_repeat('b', 64), 'data' => Crypt::encryptString('twee'), 'position' => 1])->save();

        $this->assertSame('twee', $this->shop('GET', '/artikelfoto/'.$article->id.'.'.str_repeat('b', 16))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent());
        // Without a small version the picture itself.
        $this->assertSame('twee', $this->shop('GET', '/artikelfoto/'.$article->id.'.'.str_repeat('b', 16).'/miniatuur')->assertOk()->getContent());
        $this->assertSame(base64_decode(self::PNG, true), $this->shop('GET', '/artikelfoto/'.$picture)->assertOk()->getContent());
        $this->shop('GET', '/artikelfoto/'.$article->id.'.'.str_repeat('c', 16))->assertNotFound();
    }

    public function test_the_small_address_gives_the_small_picture_and_only_that_one_for_a_year(): void
    {
        [$article, $picture] = $this->articleWithMedia();
        $full = base64_decode(self::PNG, true);

        // No small picture yet: the picture itself, but the browser asks again the next day.
        DB::table('article_images')->where('article_id', $article->id)->update(['thumb' => null]);
        $this->assertSame($full, $this->shop('GET', '/artikelfoto/'.$picture.'/miniatuur')->assertOk()->assertHeader('Cache-Control', 'max-age=86400, public')->getContent());

        $webp = (string) base64_decode('UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA', true);
        DB::table('article_images')->where('article_id', $article->id)->update(['thumb' => Crypt::encryptString($webp)]);
        foreach (['miniatuur', 'klein'] as $address) {
            $small = $this->shop('GET', '/artikelfoto/'.$picture.'/'.$address)->assertOk()->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
            $this->assertSame($webp, $small->getContent());
        }
        $this->shop('GET', '/artikelfoto/'.$article->id.'.0000000000000000/miniatuur')->assertNotFound();
    }

    public function test_the_medium_address_gives_the_medium_picture_and_only_that_one_for_a_year(): void
    {
        [$article, $picture] = $this->articleWithMedia();
        $full = base64_decode(self::PNG, true);

        $this->assertSame($full, $this->shop('GET', '/artikelfoto/'.$picture.'/middel')->assertOk()->assertHeader('Cache-Control', 'max-age=86400, public')->getContent());

        $webp = (string) base64_decode('UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA', true);
        DB::table('article_images')->where('article_id', $article->id)->update(['medium' => Crypt::encryptString($webp)]);
        $medium = $this->shop('GET', '/artikelfoto/'.$picture.'/middel')->assertOk()->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
        $this->assertSame($webp, $medium->getContent());
        $this->assertSame($full, $this->shop('GET', '/artikelfoto/'.$picture.'/miniatuur')->assertOk()->getContent());
        $this->shop('GET', '/artikelfoto/'.$article->id.'.0000000000000000/middel')->assertNotFound();
        $this->shop('GET', '/artikelfoto/'.$this->shopArticle('SPR-2', 1000)->id.'.0000000000000000/middel')->assertNotFound();
    }

    public function test_article_picture_refuses_another_hash_a_bad_id_and_an_article_outside_the_shop(): void
    {
        [$article, $picture] = $this->articleWithMedia();

        $this->shop('GET', '/artikelfoto/'.$article->id.'.0000000000000000')->assertNotFound()->assertContent('');
        $this->shop('GET', '/artikelfoto/'.$article->id)->assertNotFound();
        $this->shop('GET', '/artikelfoto/'.strtoupper($picture))->assertNotFound();
        DB::table('shop_article_terms')->where('article_id', $article->id)->update(['published' => false]);
        $this->shop('GET', '/artikelfoto/'.$picture)->assertNotFound();
    }

    public function test_public_article_pdf_is_a_download_with_the_storefronts_headers(): void
    {
        [, , $document] = $this->articleWithMedia('Blad (v2) ü.pdf');

        $response = $this->shop('GET', '/artikel-pdf/'.$document.'/naam-maakt-niet-uit.pdf')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'max-age=300, public')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox")
            ->assertHeader('Content-Disposition', "attachment; filename=\"Blad _v2_ _.pdf\"; filename*=UTF-8''Blad%20(v2)%20%C3%BC.pdf");
        self::assertShopHeaders($response);
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_article_pdf_refuses_an_internal_document_and_a_bad_id(): void
    {
        [$article, , $document] = $this->articleWithMedia();
        $this->shop('GET', '/artikel-pdf/'.$article->id.'.'.Str::uuid()->toString().'/x.pdf')->assertNotFound();
        $this->shop('GET', '/artikel-pdf/'.$article->id.'/x.pdf')->assertNotFound();
        ArticleDocument::query()->update(['public' => false]);
        $this->shop('GET', '/artikel-pdf/'.$document.'/x.pdf')->assertNotFound();
    }

    public function test_media_picture_from_beheer_is_served_for_a_year(): void
    {
        $image = app(ShopImages::class)->add((string) base64_decode(self::PNG, true), 'hero.png', null);

        $response = $this->shop('GET', '/media/'.$image['id'])->assertOk()
            ->assertHeader('Content-Type', $image['mime'])
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
        self::assertShopHeaders($response);
        $this->shop('GET', '/media/'.Str::uuid()->toString())->assertNotFound()->assertContent('');
        $this->shop('GET', '/media/niet-een-id')->assertNotFound();
    }

    public function test_shop_off_answers_niet_gevonden_and_another_method_405(): void
    {
        [, $picture] = $this->articleWithMedia();
        $this->shop('POST', '/artikelfoto/'.$picture)->assertStatus(405)->assertHeader('Allow', 'GET, HEAD')->assertContent('');
        $this->shop('DELETE', '/btw/incl/')->assertStatus(405);

        app(Settings::class)->set('modules', ['webshop' => false]);
        $this->shop('GET', '/artikelfoto/'.$picture)->assertNotFound()->assertContent('Niet gevonden.')
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->shop('GET', '/btw/excl/')->assertNotFound();
    }

    public function test_the_general_limit_is_240_a_minute_and_pictures_have_their_own_1200(): void
    {
        RateLimiter::clear('shop-route:artikelfoto:203.0.113.9');
        for ($i = 0; $i < ShopGate::VISITOR_MAX_PER_MINUTE; $i++) {
            RateLimiter::hit('shop-route:winkel:203.0.113.9', 60);
        }
        $this->shop('GET', '/btw/incl/')->assertStatus(429)
            ->assertJson(['error' => 'rate_limited', 'message' => 'Te veel verzoeken, probeer het zo opnieuw.'])
            ->assertHeader('Retry-After');
        // Pictures count apart: they still work.
        [, $picture] = $this->articleWithMedia();
        $this->shop('GET', '/artikelfoto/'.$picture)->assertOk();
    }

    public function test_vat_switch_remembers_the_choice_and_goes_back_to_the_page(): void
    {
        $excl = $this->shop('GET', '/btw/excl/', ['HTTP_REFERER' => 'https://shop.example/categorie/pompen/?p=2'])
            ->assertStatus(303)
            ->assertHeader('Location', '/categorie/pompen/?p=2')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['aquatech_shop_btw' => ['excl', 31536000, '/', false, false, 'lax']], self::cookiesOf($excl));
        $incl = $this->shop('GET', '/btw/incl/', ['HTTP_REFERER' => 'https://shop.example/', 'HTTP_X_FORWARDED_PROTO' => 'https']);
        $this->assertSame(['aquatech_shop_btw' => ['incl', 31536000, '/', false, true, 'lax']], self::cookiesOf($incl));
        // An unknown choice changes nothing; the switch itself, another site's path form or no Referer go home.
        $this->shop('GET', '/btw/iets/', ['HTTP_REFERER' => 'https://shop.example/btw/excl/'])
            ->assertStatus(303)->assertHeader('Location', '/')->assertHeaderMissing('Set-Cookie');
        $this->shop('GET', '/btw/excl')->assertHeader('Location', '/');
        $this->shop('GET', '/btw/excl/', ['HTTP_REFERER' => 'geen adres'])->assertHeader('Location', '/');
    }

    public function test_return_path_follows_the_storefront(): void
    {
        $this->assertSame('/', ShopUtilityController::returnPathOf(null));
        $this->assertSame('/a/b?x=1', ShopUtilityController::returnPathOf('http://andere.site/a/b?x=1#c'));
        $this->assertSame('/', ShopUtilityController::returnPathOf('mailto:iemand'));
        $this->assertSame('/', ShopUtilityController::returnPathOf('https://shop.example'));
        $this->assertSame('/', ShopUtilityController::returnPathOf('https://shop.example/btw/'));
    }

    public function test_sign_out_ends_the_session_clears_the_cookie_and_goes_home(): void
    {
        $user = User::factory()->create();
        $token = app(ShopSessions::class)->start($user);

        $out = $this->shop('POST', '/uitloggen/', ['HTTP_COOKIE' => 'aquatech_shopsessie='.$token, 'HTTP_SEC_FETCH_SITE' => 'same-origin'])
            ->assertStatus(303)
            ->assertHeader('Location', '../');
        $this->assertSame(['aquatech_shopsessie' => ['', 0, '/', true, false, 'lax']], self::cookiesOf($out));
        $this->assertSame(0, ShopSession::query()->count());
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop.logged_out', 'user_id' => $user->id]);

        // Over https the cookie has the __Host- prefix; without a session the cookie is still cleared.
        $secure = $this->shop('POST', '/uitloggen', ['HTTP_X_FORWARDED_PROTO' => 'https'])->assertStatus(303);
        $this->assertSame(['__Host-aquatech_shopsessie' => ['', 0, '/', true, true, 'lax']], self::cookiesOf($secure));
    }

    public function test_sign_out_from_another_site_is_refused_and_another_method_is_405(): void
    {
        $user = User::factory()->create();
        $token = app(ShopSessions::class)->start($user);

        $this->shop('POST', '/uitloggen/', ['HTTP_COOKIE' => 'aquatech_shopsessie='.$token, 'HTTP_SEC_FETCH_SITE' => 'cross-site'])
            ->assertForbidden()->assertContent('Verzoek van een andere site geweigerd.');
        $this->assertSame(1, ShopSession::query()->count());
        $this->shop('PUT', '/uitloggen/')->assertStatus(405)->assertHeader('Allow', 'GET, HEAD');
    }

    public function test_robots_keeps_everyone_out_until_the_shop_is_released(): void
    {
        $blocked = "User-agent: *\nDisallow: /\n";
        $this->shop('GET', '/robots.txt')->assertOk()->assertContent($blocked)
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertHeader('Cache-Control', 'max-age=3600, public')
            ->assertHeader('Vary', 'Host, X-Forwarded-Proto');
        app(SeoSettings::class)->save(true);
        // Released, but without a web address: still closed.
        $this->shop('GET', '/robots.txt')->assertContent($blocked);

        app(Settings::class)->set('shopPublicUrl', 'https://www.aquatechshop.nl/');
        $rules = "Allow: /\nDisallow: /app/\nDisallow: /api/\nDisallow: /winkelwagen/\nDisallow: /afrekenen/\nDisallow: /account/\nDisallow: /inloggen/\nDisallow: /registreren/\nDisallow: /planner/\nDisallow: /bestelling/\nDisallow: /bestellingen/\nDisallow: /groothandel/\nDisallow: /zoeken/\nDisallow: /adres/\nDisallow: /mollie/\nDisallow: /zakelijk-aanvraag/";
        $named = "User-agent: Googlebot\nUser-agent: Bingbot\nUser-agent: GPTBot\nUser-agent: OAI-SearchBot\nUser-agent: ChatGPT-User\nUser-agent: PerplexityBot\nUser-agent: Perplexity-User\nUser-agent: ClaudeBot\nUser-agent: Claude-SearchBot\nUser-agent: Claude-User\nUser-agent: Google-Extended\nUser-agent: Applebot-Extended";
        $this->shop('GET', '/robots.txt')->assertOk()
            ->assertContent($named."\n".$rules."\n\nUser-agent: *\n".$rules."\n\nSitemap: https://www.aquatechshop.nl/sitemap.xml\n");

        // The shop off: the old server answered the closed file itself, without the storefront's cache.
        app(Settings::class)->set('modules', ['webshop' => false]);
        $this->shop('GET', '/robots.txt')->assertOk()->assertContent($blocked)->assertHeaderMissing('Vary');
    }

    public function test_public_url_is_cleaned_as_the_storefront_did(): void
    {
        $this->assertSame('https://shop.example/', ShopUtilityController::cleanPublicUrl('https://shop.example'));
        $this->assertSame('https://shop.example/winkel/', ShopUtilityController::cleanPublicUrl(' https://SHOP.example/winkel '));
        $this->assertSame('http://localhost:8080/', ShopUtilityController::cleanPublicUrl('http://localhost:8080'));
        $this->assertSame('', ShopUtilityController::cleanPublicUrl('http://shop.example/'));
        $this->assertSame('', ShopUtilityController::cleanPublicUrl('https://u:p@shop.example/'));
        $this->assertSame('', ShopUtilityController::cleanPublicUrl(''));
    }

    public function test_document_name_and_uri_component_follow_javascript(): void
    {
        $this->assertSame('document.pdf', ShopFileController::documentName('""'));
        $this->assertSame('ab.pdf', ShopFileController::documentName("a\"b\n.pdf"));
        $this->assertSame("a!*'()%20%C3%A9~-_.", ShopFileController::uriComponent("a!*'() é~-_."));
    }

    public function test_suggestions_give_a_few_products_with_their_page_and_no_cache(): void
    {
        $this->shopArticle('SPR-1', 1000, ['name' => 'Sproeier rond']);
        $this->shopArticle('SPR-2', 1000, ['name' => 'Sproeier kwart']);
        $this->shopArticle('POMP-1', 1000, ['name' => 'Pomp'], [], false);

        $answer = $this->shop('GET', '/zoeken/suggesties?q=%20sproeier%20')->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=utf-8')
            ->assertHeader('Cache-Control', 'no-store, private');
        self::assertShopHeaders($answer);
        $items = $answer->json('items');
        $this->assertIsArray($items);
        $this->assertSame(['SPR-2', 'SPR-1'], array_column($items, 'code'));
        $this->assertSame(['name' => 'Sproeier kwart', 'code' => 'SPR-2', 'category' => 'Overig', 'url' => 'product/sproeier-kwart-spr-2/'], $items[0]);

        // Under two characters, repeated or as a list: nothing (Express read q=a&q=b as a list).
        $this->shop('GET', '/zoeken/suggesties?q=s')->assertExactJson(['items' => []]);
        $this->shop('GET', '/zoeken/suggesties?q=sproeier&q=sproeier')->assertExactJson(['items' => []]);
        $this->shop('GET', '/zoeken/suggesties?q[]=sproeier')->assertExactJson(['items' => []]);
        $this->shop('POST', '/zoeken/suggesties')->assertStatus(405)->assertHeader('Allow', 'GET, HEAD');
    }

    public function test_suggestions_have_their_own_limit_and_send_an_etag(): void
    {
        RateLimiter::clear('shop-route:suggesties:203.0.113.9');
        $first = $this->shop('GET', '/zoeken/suggesties?q=xx')->assertOk();
        $etag = (string) $first->headers->get('ETag');
        $this->assertSame(ShopGate::etagOf('{"items":[]}'), $etag);
        $this->assertMatchesRegularExpression('#^W/"c-[A-Za-z0-9+/]{27}"$#', $etag);
        $this->shop('GET', '/zoeken/suggesties?q=xx', ['HTTP_IF_NONE_MATCH' => $etag])->assertStatus(304)->assertContent('');
        $this->shop('GET', '/zoeken/suggesties?q=xx', ['HTTP_IF_NONE_MATCH' => $etag, 'HTTP_CACHE_CONTROL' => 'no-cache'])->assertOk();
        for ($request = 3; $request < 120; $request++) {
            $this->shop('GET', '/zoeken/suggesties?q=xx');
        }
        $this->shop('GET', '/zoeken/suggesties?q=xx')->assertStatus(429)->assertJson(['error' => 'rate_limited']);
    }

    public function test_sitemap_llms_and_feed_exist_only_once_the_shop_is_released(): void
    {
        $this->shopArticle('SPR-1', 1000, ['name' => 'Sproeier rond']);
        foreach (['/sitemap.xml', '/llms.txt', '/productfeed.xml'] as $path) {
            self::assertShopHeaders($this->shop('GET', $path)->assertNotFound()->assertContent(''));
        }
        app(SeoSettings::class)->save(true);
        app(Settings::class)->set('shopPublicUrl', 'https://www.aquatechshop.nl');

        $sitemap = $this->shop('GET', '/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=utf-8')
            ->assertHeader('Cache-Control', 'max-age=3600, public')
            ->assertHeader('Vary', 'Host, X-Forwarded-Proto');
        $this->assertStringContainsString('<url><loc>https://www.aquatechshop.nl/product/sproeier-rond-spr-1/</loc>', (string) $sitemap->getContent());
        $this->assertStringContainsString('<url><loc>https://www.aquatechshop.nl/pagina/algemene-voorwaarden/</loc></url>', (string) $sitemap->getContent());
        $llms = (string) $this->shop('GET', '/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8')->getContent();
        $this->assertStringStartsWith("# Aquatechshop.nl\n\n> ", $llms);
        $this->assertStringEndsWith("- [Productfeed](https://www.aquatechshop.nl/productfeed.xml)\n", $llms);
        // Without a picture an article is not in the feed (Merchant Center requires one).
        $feed = (string) $this->shop('GET', '/productfeed.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<title>Aquatechshop.nl</title>', $feed);
        $this->assertStringNotContainsString('<item>', $feed);

        app(Settings::class)->set('modules', ['webshop' => false]);
        $this->shop('GET', '/sitemap.xml')->assertNotFound()->assertContent('Niet gevonden.');
    }

    /** @var array{docs: list<array<string, string|int>>, status: int} What the fake PDOK answers now. */
    private array $pdokAnswer = ['docs' => [], 'status' => 200];

    /**
     * PDOK answers with these BAG addresses from now on.
     *
     * @param  list<array<string, string|int>>  $docs
     */
    private function pdok(array $docs, int $status = 200): void
    {
        if ($this->pdokAnswer === ['docs' => [], 'status' => 200] && $docs !== []) {
            Http::fake(['api.pdok.nl/*' => fn () => Http::response(['response' => ['docs' => $this->pdokAnswer['docs']]], $this->pdokAnswer['status'])]);
        }
        $this->pdokAnswer = ['docs' => $docs, 'status' => $status];
    }

    public function test_address_lookup_answers_as_the_storefront_did(): void
    {
        RateLimiter::clear('shop-route:adres:203.0.113.9');
        $plain = ['straatnaam' => 'Kerkstraat', 'huisnummer' => 12, 'huisletter' => '', 'huisnummertoevoeging' => '', 'postcode' => '1234AB', 'woonplaatsnaam' => 'Nunspeet'];
        $this->pdok([$plain, [...$plain, 'huisletter' => 'a']]);

        $found = $this->shop('GET', '/adres/?postcode=1234%20ab&huisnummer=%20012%20')->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=utf-8')->assertHeader('Cache-Control', 'no-store, private');
        self::assertShopHeaders($found);
        $this->assertSame('{"found":true,"street":"Kerkstraat","houseNumber":"12","suffix":"","suffixRequired":false,"postcode":"1234 AB","city":"Nunspeet"}', $found->getContent());
        $this->shop('GET', '/adres/?postcode=1234AB&huisnummer=12&toevoeging=-a')->assertExactJson(['found' => true, 'street' => 'Kerkstraat', 'houseNumber' => '12', 'suffix' => 'A', 'suffixRequired' => false, 'postcode' => '1234 AB', 'city' => 'Nunspeet']);
        $this->shop('GET', '/adres/?postcode=1234AB&huisnummer=12&toevoeging=b')->assertExactJson(['found' => false, 'suffixUnknown' => true]);
        $this->shop('GET', '/adres/?postcode=1234SA&huisnummer=12')->assertStatus(400)
            ->assertExactJson(['error' => 'invalid', 'message' => 'Vul een geldige postcode (1234 AB) en een huisnummer in.']);
        $this->shop('POST', '/adres/')->assertStatus(405);

        // Only addresses with an addition: the addition is needed. Nothing at all: not found. PDOK down: 502.
        $this->pdok([[...$plain, 'huisnummer' => 13, 'huisnummertoevoeging' => '2']]);
        $this->shop('GET', '/adres/?postcode=1234AB&huisnummer=13')->assertExactJson(['found' => false, 'suffixRequired' => true]);
        $this->pdok([]);
        $this->shop('GET', '/adres/?postcode=1234AB&huisnummer=14')->assertExactJson(['found' => false]);
        $this->pdok([], 500);
        $this->shop('GET', '/adres/?postcode=1234AB&huisnummer=16')->assertStatus(502)
            ->assertExactJson(['error' => 'unavailable', 'message' => 'Het adres kon nu niet worden opgezocht. Probeer het later opnieuw.']);
        for ($request = 8; $request <= 30; $request++) {
            $this->shop('GET', '/adres/?postcode=1234AB&huisnummer=12');
        }
        $this->shop('GET', '/adres/?postcode=1234AB&huisnummer=12')->assertStatus(429);
    }

    public function test_vat_check_needs_an_account_and_gives_name_and_address_reading(): void
    {
        RateLimiter::clear('shop-route:vies-afrekenen:203.0.113.9');
        Http::fake(['ec.europa.eu/*' => Http::response(['valid' => true, 'name' => "Tuin\u{0001}bedrijf BV ", 'address' => "KERKSTRAAT 00012 A\r\n1234AB  NUNSPEET\n\n"])]);
        $this->shop('GET', '/btw/?nummer=NL123456789B01')->assertStatus(401)->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['error' => 'login_required', 'message' => 'Log in om een btw-nummer te controleren.']);

        $cookie = ['HTTP_COOKIE' => 'aquatech_shopsessie='.app(ShopSessions::class)->start(User::factory()->create())];
        $this->shop('GET', '/btw/?nummer=nl%20123.456.789-b01', $cookie)->assertOk()->assertExactJson([
            'vatNumber' => 'NL123456789B01', 'status' => 'geldig', 'name' => 'Tuin bedrijf BV',
            'address' => ['postcode' => '1234AB', 'houseNumber' => '12', 'suffix' => 'A'],
        ]);
        $this->shop('GET', '/btw/?nummer=XX1', $cookie)->assertExactJson(['vatNumber' => 'XX1', 'status' => 'ongeldig', 'name' => '', 'address' => null]);
        Http::assertSentCount(1);
        $this->assertSame('', ShopLookupController::cleanAddress("---\nergens"));
        $this->assertSame("A\nB", ShopLookupController::cleanAddress(" A \r\n\n B\u{0007}"));
    }
}
