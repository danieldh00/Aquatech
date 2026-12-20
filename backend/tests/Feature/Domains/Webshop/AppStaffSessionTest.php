<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Storefront\Models\AppStaffSession;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;
use Tests\TestCase;

/**
 * The app session read on a shop page (Melding: TAK-0183): only the browser's own signed-in app account counts, and
 * nothing of an earlier visitor's session carries over to the next one.
 */
final class AppStaffSessionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Stores a session with the given login (or none) and returns the request carrying its cookies.
     */
    private function requestWithSession(?User $user): Request
    {
        $shared = app(SessionManager::class)->driver();
        $this->assertInstanceOf(Store::class, $shared);
        // A copy of the app's own store: written exactly as the app writes its sessions (serialization, encryption).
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

        return new Request([], [], [], [], [], ['HTTP_COOKIE' => 'XSRF-TOKEN=x; '.$name.'='.urlencode($cookie)]);
    }

    public function test_a_staff_login_is_read_and_never_carries_over_to_the_next_visitor(): void
    {
        $staff = User::factory()->withRole('installateur')->create();
        $reader = app(AppStaffSession::class);

        $this->assertTrue($reader->isStaff($this->requestWithSession($staff)));
        // The same reader (a long-running worker keeps it) with a valid session without login.
        $this->assertNull($reader->user($this->requestWithSession(null)));
        $this->assertFalse($reader->isStaff($this->requestWithSession(null)));
    }

    public function test_a_customer_login_or_a_missing_xsrf_cookie_is_not_staff(): void
    {
        $customer = User::factory()->withRole('klant')->create();
        $reader = app(AppStaffSession::class);

        $this->assertFalse($reader->isStaff($this->requestWithSession($customer)));
        $request = $this->requestWithSession(User::factory()->withRole('installateur')->create());
        $request->headers->set('Cookie', (string) preg_replace('/XSRF-TOKEN=x; /', '', (string) $request->headers->get('Cookie')));
        $request->cookies->remove('XSRF-TOKEN');
        $this->assertFalse($reader->isStaff($request));
    }

    public function test_beheer_without_confirmed_2fa_or_a_disabled_account_is_not_staff(): void
    {
        // Melding: TAK-0310. The app only lets such a beheerder set up 2FA, so the shop does not treat them as staff.
        $reader = app(AppStaffSession::class);

        $this->assertFalse($reader->isStaff($this->requestWithSession(User::factory()->withRole('beheerder')->create())));
        $this->assertFalse($reader->isStaff($this->requestWithSession(User::factory()->admin()->disabled()->create())));
        $this->assertTrue($reader->isStaff($this->requestWithSession(User::factory()->admin()->create())));
    }
}
