<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Content\ShopContent;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use App\Domains\Webshop\Storefront\Models\ShopPreview;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The concept preview of the shop content (`?voorbeeld=1`, Melding: TAK-0203): only staff with `beheer`, signed in to
 * the app, sees the drafts; anyone else sees the published shop. A preview page is never stored or indexed.
 */
final class ShopPreviewTest extends TestCase
{
    use RefreshDatabase, WebshopOn;

    /** The Cookie header of a stored app session with this login (or none), as the browser sends it to the shop. */
    private function sessionCookie(?User $user): string
    {
        $shared = app(SessionManager::class)->driver();
        $this->assertInstanceOf(Store::class, $shared);
        $store = clone $shared;
        $store->flush();
        $store->setId(null);
        $store->start();
        if ($user !== null) {
            $store->put('login_web_'.sha1(SessionGuard::class), $user->id);
        }
        $store->save();
        $name = config()->string('session.cookie');
        $encrypter = app(Encrypter::class);
        $cookie = $encrypter->encrypt(CookieValuePrefix::create($name, $encrypter->getKey()).$store->getId(), false);

        return 'XSRF-TOKEN=x; '.$name.'='.urlencode($cookie);
    }

    private function shopRequest(string $uri, string $cookie): Request
    {
        $query = (string) parse_url($uri, PHP_URL_QUERY);
        parse_str($query, $parameters);

        return new Request($parameters, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => $query, 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'HTTP_COOKIE' => $cookie]);
    }

    /** The site notice the shop pages would show for this request. */
    private function noticeFor(Request $request): mixed
    {
        $this->app->instance('request', $request);

        return data_get(app(ShopModelSource::class)->content(), 'site.notice.text');
    }

    public function test_only_staff_with_beheer_sees_the_drafts(): void
    {
        $admin = User::factory()->admin()->create();
        app(ShopContent::class)->saveDraft('site', ['notice' => ['text' => 'Zomeractie', 'color' => 'green']], $admin->id);
        $adminCookie = $this->sessionCookie($admin);
        $preview = app(ShopPreview::class);

        $this->assertTrue($preview->active($this->shopRequest('/?voorbeeld=1', $adminCookie)));
        $this->assertSame('Zomeractie', $this->noticeFor($this->shopRequest('/?voorbeeld=1', $adminCookie)));

        // Without the query, without beheer, as a customer, without login or disabled: the published shop.
        $this->assertNotSame('Zomeractie', $this->noticeFor($this->shopRequest('/', $adminCookie)));
        $this->assertFalse($preview->active($this->shopRequest('/?voorbeeld=1', $this->sessionCookie(User::factory()->withRole('installateur')->create()))));
        $this->assertFalse($preview->active($this->shopRequest('/?voorbeeld=1', $this->sessionCookie(User::factory()->withRole('klant')->create()))));
        $this->assertFalse($preview->active($this->shopRequest('/?voorbeeld=1', $this->sessionCookie(null))));
        $this->assertFalse($preview->active($this->shopRequest('/?voorbeeld=1', '')));
        // Melding: TAK-0310: a beheerder whose mandatory 2FA is not confirmed yet gets the published shop too.
        $withoutTwoFactor = $this->sessionCookie(User::factory()->withRole('beheerder')->create());
        $this->assertFalse($preview->active($this->shopRequest('/?voorbeeld=1', $withoutTwoFactor)));
        $this->assertNotSame('Zomeractie', $this->noticeFor($this->shopRequest('/?voorbeeld=1', $withoutTwoFactor)));
        $disabled = $this->sessionCookie(User::factory()->admin()->disabled()->create());
        $this->assertFalse($preview->active($this->shopRequest('/?voorbeeld=1', $disabled)));
        $this->assertNotSame('Zomeractie', $this->noticeFor($this->shopRequest('/?voorbeeld=1', $disabled)));
    }

    public function test_a_preview_page_is_never_stored_or_indexed(): void
    {
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => ['<title>x</title>'], 'body' => '<body>drawn</body>'])]);
        $cookie = $this->sessionCookie(User::factory()->admin()->create());

        /** @var TestResponse<Response> $preview */
        $preview = TestResponse::fromBaseResponse($this->app->handle($this->shopRequest('/over-ons/?voorbeeld=1', $cookie)));
        $preview->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex');
    }
}
