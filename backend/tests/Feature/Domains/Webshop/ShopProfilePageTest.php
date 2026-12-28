<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\ServiceRequests\Season\SeasonUnsubscribe;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\AccountMail;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Storefront\Models\ShopPageState;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Mijn profiel of a webshop customer (Melding: TAK-0172): the page at /account/profiel/ and the link that confirms a new
 * e-mail address. Only the own account from the shop session cookie, only customers, forms only from the own site.
 */
final class ShopProfilePageTest extends TestCase
{
    use RefreshDatabase;

    /** When true the fake SSR server answers 500 (Http::fake keeps the first stub, so a flag instead of a second fake). */
    private bool $ssrDown = false;

    private const PASSWORD = 'Tuin-Plan-2026!';

    private const NEW_PASSWORD = 'Nieuw-Wachtwoord-2027?';

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Mail::fake();
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response('', 200),
            // The fake SSR server prints the page part and the root, so the test can read what the page would show.
            'ssr.test:13714/*' => fn (ClientRequest $request) => $this->ssrDown ? Http::response('', 500) : Http::response(self::drawn($request)),
        ]);
    }

    /**
     * What the fake SSR server draws: the title in the head, root and page part as JSON in the body.
     *
     * @return array{head: list<string>, body: string}
     */
    private static function drawn(ClientRequest $request): array
    {
        $title = data_get($request->data(), 'props.model.head.title');

        return [
            'head' => ['<title>'.(is_string($title) ? $title : '').'</title>'],
            'body' => '<body>'.json_encode(['root' => data_get($request->data(), 'props.model.root'), 'page' => data_get($request->data(), 'props.model.page')]).'</body>',
        ];
    }

    /**
     * A customer account with a shop session.
     *
     * @return array{0: User, 1: string} The account and the session token.
     */
    private function customer(string $email = 'jan@example.nl'): array
    {
        $user = User::factory()->withRole('klant')->create(['name' => 'Jan Tuin', 'email' => $email, 'password' => self::PASSWORD, 'phone' => null]);

        return [$user, app(ShopSessions::class)->start($user)];
    }

    /** Web address of the shop and a complete Graph mail account: then a new address is confirmed by mail. */
    private function withMail(): void
    {
        $settings = app(Settings::class);
        $settings->set('shopPublicUrl', 'https://shop.test/');
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
    }

    /**
     * A request that keeps the trailing slash (nginx never trims it) with the session cookie of the storefront.
     *
     * @param  array<string, string>  $form
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    private function send(string $uri, string $method = 'GET', string $session = '', array $form = [], array $server = []): TestResponse
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $server = [
            'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY),
            'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            ...($session !== '' ? ['HTTP_COOKIE' => 'andere=1; aquatech_shopsessie='.$session] : []),
            ...$server,
        ];

        return TestResponse::fromBaseResponse($this->app->handle(new Request($query, $form, [], [], [], $server)));
    }

    /**
     * The fields of a link from the mail.
     *
     * @return array<string, string>
     */
    private static function linkOf(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $link = [];
        foreach ($query as $name => $value) {
            $link[(string) $name] = is_string($value) ? $value : '';
        }

        return $link;
    }

    /**
     * The page part the page would show (from the fake SSR server).
     *
     * @param  TestResponse<Response>  $response
     * @return array<mixed>
     */
    private static function pageOf(TestResponse $response): array
    {
        preg_match('/<body>(.*)<\/body>/s', (string) $response->getContent(), $found);
        $data = json_decode($found[1] ?? 'null', true);
        self::assertIsArray($data);
        self::assertIsArray($data['page']);

        return $data['page'];
    }

    public function test_without_a_session_the_visitor_goes_to_log_in_and_staff_to_the_app_profile(): void
    {
        $this->send('/account/profiel/')->assertStatus(302)->assertHeader('Location', '../../inloggen/');
        $this->send('/account/profiel/', 'GET', 'sps_'.str_repeat('x', 48))->assertHeader('Location', '../../inloggen/');
        // A session header from the browser itself never counts: only the storefront's cookie.
        [, $session] = $this->customer();
        $this->send('/account/profiel/', 'GET', '', [], ['HTTP_X_SHOP_SESSION' => $session])->assertHeader('Location', '../../inloggen/');
        $this->send('/account/profiel/', 'POST', '', ['actie' => 'gegevens', 'naam' => 'X'])->assertStatus(303)->assertHeader('Location', '../../inloggen/');

        $staff = User::factory()->withRole('installateur')->create();
        $staffSession = app(ShopSessions::class)->start($staff);
        $this->send('/account/profiel/', 'GET', $staffSession)->assertStatus(302)->assertHeader('Location', '../../app/profiel/');
        $this->send('/account/profiel/', 'POST', $staffSession, ['actie' => 'gegevens', 'naam' => 'X'])->assertStatus(303);
        $this->assertNotSame('X', $staff->refresh()->name);

        // Over https only the __Host- cookie counts.
        $this->send('/account/profiel/', 'GET', $session, [], ['HTTPS' => 'on'])->assertHeader('Location', '../../inloggen/');
        $this->send('/account/profiel/', 'GET', '', [], ['HTTPS' => 'on', 'HTTP_COOKIE' => '__Host-aquatech_shopsessie='.$session])->assertOk();
    }

    public function test_the_page_shows_the_own_account_with_the_layout_of_the_storefront(): void
    {
        [$user, $session] = $this->customer();
        $this->customer('ander@example.nl');

        $response = $this->send('/account/profiel/?melding=gegevens&x=1', 'GET', $session)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex')
            ->assertHeader('Content-Security-Policy', ShopPageState::csp('', ''));
        $this->assertStringContainsString('<title>Mijn profiel – Aquatechshop.nl</title>', (string) $response->getContent());
        $page = self::pageOf($response);
        $this->assertSame(['kind' => 'profile', 'notice' => 'Je gegevens zijn opgeslagen.', 'form' => '', 'error' => '', 'name' => 'Jan Tuin', 'phone' => '', 'email' => 'jan@example.nl', 'newEmail' => '', 'emailVerified' => true], $page);
        $this->assertStringContainsString('"root":"..\/..\/"', (string) $response->getContent());
        // The frame is built here (Melding: TAK-0183): nothing of the page goes to the old storefront.
        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'ssr.test') && data_get($request->data(), 'props.model.scripts') === ['page' => ''] && data_get($request->data(), 'props.model.head.noindex') === true);
        $this->send('/account/profiel/?melding=<script>', 'GET', $session)->assertOk();
        $this->assertSame('', self::pageOf($this->send('/account/profiel/?melding=onbekend', 'GET', $session))['notice']);
        unset($user);
    }

    public function test_an_address_without_slash_is_redirected_and_a_failing_ssr_server_gives_a_clear_503(): void
    {
        [, $session] = $this->customer();
        $this->send('/account/profiel?melding=gegevens', 'GET', $session)->assertStatus(302)->assertHeader('Location', 'profiel/?melding=gegevens');
        $this->send('/account/profiel/e-mail?id=1', 'GET')->assertStatus(302)->assertHeader('Location', 'e-mail/?id=1');

        // When the SSR server cannot draw the page: a clear 503.
        $this->ssrDown = true;
        $this->send('/account/profiel/', 'GET', $session)->assertStatus(503)->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_name_and_phone_are_saved_and_checked(): void
    {
        [$user, $session] = $this->customer();
        [$other] = $this->customer('ander@example.nl');

        // There is no account id in the form: a smuggled id or e-mail never selects another account.
        $this->send('/account/profiel/', 'POST', $session, ['actie' => 'gegevens', 'naam' => "  Jan   de\tTuin ", 'telefoon' => '+31 6 1234 5678', 'id' => $other->id, 'user_id' => $other->id, 'email' => 'ander@example.nl'])
            ->assertStatus(303)->assertHeader('Location', './?melding=gegevens');
        $fresh = $user->refresh();
        $this->assertSame('Jan de Tuin', $fresh->name);
        $this->assertSame('+31 6 1234 5678', $fresh->phone);
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop.profile_updated', 'user_id' => $user->id]);
        $this->assertSame('Jan Tuin', $other->refresh()->name);
        $this->assertNull($other->phone);

        $error = $this->send('/account/profiel/', 'POST', $session, ['actie' => 'gegevens', 'naam' => '', 'telefoon' => 'bel me'])->assertStatus(422);
        $page = self::pageOf($error);
        $this->assertSame('gegevens', $page['form']);
        $this->assertSame('', $page['name']);
        $this->assertSame('bel me', $page['phone']);
        $this->send('/account/profiel/', 'POST', $session, ['actie' => 'gegevens', 'naam' => 'Jan', 'telefoon' => 'bel me'])->assertStatus(422);
        $this->send('/account/profiel/', 'POST', $session, ['actie' => 'iets', 'naam' => 'Jan'])->assertStatus(422);
        // Clearing the phone number.
        $this->send('/account/profiel/', 'POST', $session, ['actie' => 'gegevens', 'naam' => 'Jan', 'telefoon' => ''])->assertStatus(303);
        $this->assertNull($user->refresh()->phone);
    }

    public function test_a_form_from_another_site_is_refused(): void
    {
        [$user, $session] = $this->customer();
        $form = ['actie' => 'gegevens', 'naam' => 'Overgenomen'];

        $this->send('/account/profiel/', 'POST', $session, $form, ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden();
        $this->send('/account/profiel/', 'POST', $session, $form, ['HTTP_SEC_FETCH_SITE' => 'same-site'])->assertForbidden();
        $this->send('/account/profiel/', 'POST', $session, $form, ['HTTP_ORIGIN' => 'https://evil.example'])->assertForbidden();
        $this->send('/account/profiel/e-mail/', 'POST', '', ['id' => $user->id], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden();
        $this->assertSame('Jan Tuin', $user->refresh()->name);

        $this->send('/account/profiel/', 'POST', $session, $form, ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_ORIGIN' => 'http://localhost'])->assertStatus(303);
        $this->assertSame('Overgenomen', $user->refresh()->name);
    }

    public function test_the_password_changes_with_the_current_password_and_other_sessions_end(): void
    {
        [$user, $session] = $this->customer();
        $other = app(ShopSessions::class)->start($user);
        [, $otherCustomer] = $this->customer('ander@example.nl');
        $form = ['actie' => 'wachtwoord', 'huidig_wachtwoord' => self::PASSWORD, 'wachtwoord' => self::NEW_PASSWORD, 'wachtwoord2' => self::NEW_PASSWORD];

        $this->assertSame('Je huidige wachtwoord klopt niet.', self::pageOf($this->send('/account/profiel/', 'POST', $session, ['huidig_wachtwoord' => 'fout'] + $form)->assertStatus(422))['error']);
        $this->send('/account/profiel/', 'POST', $session, ['huidig_wachtwoord' => ''] + $form)->assertStatus(422);
        $this->send('/account/profiel/', 'POST', $session, ['wachtwoord2' => 'anders'] + $form)->assertStatus(422);
        $this->send('/account/profiel/', 'POST', $session, ['wachtwoord' => 'kort', 'wachtwoord2' => 'kort'] + $form)->assertStatus(422);
        $this->send('/account/profiel/', 'POST', $session, ['wachtwoord' => self::PASSWORD, 'wachtwoord2' => self::PASSWORD] + $form)->assertStatus(422);
        $this->assertTrue(Hash::check(self::PASSWORD, (string) $user->refresh()->password));

        $this->send('/account/profiel/', 'POST', $session, $form)->assertStatus(303)->assertHeader('Location', './?melding=wachtwoord');
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, (string) $user->refresh()->password));
        // This session stays, the other session of the account ends, another account is untouched.
        $this->send('/account/profiel/', 'GET', $session)->assertOk();
        $this->send('/account/profiel/', 'GET', $other)->assertHeader('Location', '../../inloggen/');
        $this->send('/account/profiel/', 'GET', $otherCustomer)->assertOk();
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop.password_changed', 'user_id' => $user->id]);
    }

    public function test_wrong_current_passwords_are_limited_per_account(): void
    {
        [$user, $session] = $this->customer();
        $form = ['actie' => 'wachtwoord', 'huidig_wachtwoord' => 'fout', 'wachtwoord' => self::NEW_PASSWORD, 'wachtwoord2' => self::NEW_PASSWORD];
        for ($i = 0; $i < 5; $i++) {
            $this->send('/account/profiel/', 'POST', $session, $form)->assertStatus(422);
        }
        // Blocked now, also with the right password.
        $this->send('/account/profiel/', 'POST', $session, ['huidig_wachtwoord' => self::PASSWORD] + $form)->assertStatus(429);
        $this->assertTrue(Hash::check(self::PASSWORD, (string) $user->refresh()->password));
    }

    public function test_saves_are_limited_per_account(): void
    {
        [, $session] = $this->customer();
        for ($i = 0; $i < 30; $i++) {
            $this->send('/account/profiel/', 'POST', $session, ['actie' => 'gegevens', 'naam' => 'Jan '.$i])->assertStatus(303);
        }
        $this->send('/account/profiel/', 'POST', $session, ['actie' => 'gegevens', 'naam' => 'Jan'])->assertStatus(429);
    }

    public function test_a_new_email_address_is_confirmed_by_a_link_to_that_address(): void
    {
        $this->withMail();
        [$user, $session] = $this->customer();
        $this->customer('bezet@example.nl');
        $form = ['actie' => 'e-mail', 'email' => 'Nieuw@Example.NL', 'huidig_wachtwoord' => self::PASSWORD];

        $this->send('/account/profiel/', 'POST', $session, ['huidig_wachtwoord' => 'fout'] + $form)->assertStatus(422);
        $this->send('/account/profiel/', 'POST', $session, ['email' => 'geen-adres'] + $form)->assertStatus(422);
        $this->send('/account/profiel/', 'POST', $session, ['email' => 'JAN@example.nl'] + $form)->assertStatus(422);
        $this->assertSame('Er is al een account met dit e-mailadres.', self::pageOf($this->send('/account/profiel/', 'POST', $session, ['email' => 'bezet@example.nl'] + $form)->assertStatus(422))['error']);
        Mail::assertNothingQueued();

        $this->send('/account/profiel/', 'POST', $session, $form)->assertStatus(303)->assertHeader('Location', './?melding=e-mail-verstuurd');
        $this->assertSame('jan@example.nl', $user->refresh()->email);
        $url = '';
        Mail::assertQueued(AccountMail::class, function (AccountMail $mail) use (&$url): bool {
            if ($mail->kind === AccountMail::EMAIL_CHANGE && $mail->hasTo('nieuw@example.nl')) {
                $url = $mail->url;

                return true;
            }

            return false;
        });
        Mail::assertQueued(AccountMail::class, fn (AccountMail $mail): bool => $mail->kind === AccountMail::EMAIL_CHANGE_NOTICE && $mail->hasTo('jan@example.nl') && $mail->url === 'https://shop.test/account/profiel/');
        $this->assertStringStartsWith('https://shop.test/account/profiel/e-mail/?', $url);
        $query = (string) parse_url($url, PHP_URL_QUERY);
        $link = self::linkOf($url);

        // Opening the link changes nothing; it shows the button with the link fields.
        $page = self::pageOf($this->send('/account/profiel/e-mail/?'.$query)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer'));
        $this->assertSame('confirm', $page['state']);
        $this->assertSame('nieuw@example.nl', $page['email']);
        $this->assertSame('jan@example.nl', $user->refresh()->email);

        // A changed field breaks the signature.
        $this->assertSame('invalid', self::pageOf($this->send('/account/profiel/e-mail/', 'POST', '', ['email' => 'kaper@example.nl'] + $link)->assertStatus(422))['state']);
        $this->assertSame('invalid', self::pageOf($this->send('/account/profiel/e-mail/?'.str_replace('nieuw', 'kaper', $query)))['state']);

        $this->assertSame('done', self::pageOf($this->send('/account/profiel/e-mail/', 'POST', '', $link)->assertOk())['state']);
        $fresh = $user->refresh();
        $this->assertSame('nieuw@example.nl', $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop.email_changed', 'user_id' => $user->id]);
        // The link works once: the signature covers the old address.
        $this->send('/account/profiel/e-mail/', 'POST', '', $link)->assertStatus(422);
    }

    public function test_the_link_in_a_seizoensherinnering_stops_the_mails_after_the_button(): void
    {
        [$user] = $this->customer();
        $user->forceFill(['preferences' => ['theme' => 'dark']])->save();
        $path = '/account/seizoensherinneringen/';
        $url = SeasonUnsubscribe::url('https://shop.test/', $user->id);
        $this->assertStringStartsWith('https://shop.test'.$path.'?', $url);
        $query = (string) parse_url($url, PHP_URL_QUERY);
        $link = self::linkOf($url);

        // Opening the link changes nothing (mail scanners do that too) and shows nothing about the customer.
        $page = $this->send($path.'?'.$query)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertSame('confirm', self::pageOf($page)['state']);
        $this->assertStringNotContainsString('jan@example.nl', (string) $page->getContent());
        $this->assertSame('invalid', self::pageOf($this->send($path.'?id='.$user->id))['state']);

        $this->send($path, 'POST', '', $link, ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden();
        $other = User::factory()->create();
        $this->assertSame('invalid', self::pageOf($this->send($path, 'POST', '', ['id' => $other->id] + $link)->assertStatus(422))['state']);
        $this->assertSame(['theme' => 'dark'], $user->refresh()->preferences);

        $this->assertSame('done', self::pageOf($this->send($path, 'POST', '', $link)->assertOk())['state']);
        $this->assertEquals(['theme' => 'dark', 'seasonReminders' => false], $user->refresh()->preferences);
        $this->assertDatabaseHas('audit_log', ['event' => 'season_reminders.unsubscribed', 'user_id' => $user->id]);
    }

    public function test_an_expired_or_taken_link_changes_nothing(): void
    {
        $this->withMail();
        [$user, $session] = $this->customer();
        $this->send('/account/profiel/', 'POST', $session, ['actie' => 'e-mail', 'email' => 'nieuw@example.nl', 'huidig_wachtwoord' => self::PASSWORD])->assertStatus(303);
        $url = '';
        Mail::assertQueued(AccountMail::class, function (AccountMail $mail) use (&$url): bool {
            $url = $mail->kind === AccountMail::EMAIL_CHANGE ? $mail->url : $url;

            return true;
        });
        $link = self::linkOf($url);

        // Someone else took the address in the meantime.
        User::factory()->withRole('klant')->create(['email' => 'nieuw@example.nl']);
        $this->assertSame('taken', self::pageOf($this->send('/account/profiel/e-mail/', 'POST', '', $link)->assertStatus(409))['state']);
        DB::table('users')->where('email', 'nieuw@example.nl')->where('id', '!=', $user->id)->delete();

        $this->travel(25)->hours();
        $this->send('/account/profiel/e-mail/', 'POST', '', $link)->assertStatus(422);
        $this->assertSame('jan@example.nl', $user->refresh()->email);
    }

    public function test_link_attempts_are_limited_per_visitor(): void
    {
        $link = ['id' => '0193a1c2-7d4e-7f00-8a00-000000000001', 'email' => 'x@example.nl', 'exp' => (string) (time() + 60), 'sig' => str_repeat('a', 64)];
        for ($i = 0; $i < 10; $i++) {
            $this->send('/account/profiel/e-mail/', 'POST', '', $link)->assertStatus(422);
        }
        $this->assertSame('limit', self::pageOf($this->send('/account/profiel/e-mail/', 'POST', '', $link)->assertStatus(429))['state']);
    }

    public function test_without_mail_the_address_changes_directly_and_counts_as_not_confirmed(): void
    {
        [$user, $session] = $this->customer();
        $this->send('/account/profiel/', 'POST', $session, ['actie' => 'e-mail', 'email' => 'nieuw@example.nl', 'huidig_wachtwoord' => self::PASSWORD])
            ->assertStatus(303)->assertHeader('Location', './?melding=e-mail-gewijzigd');
        $fresh = $user->refresh();
        $this->assertSame('nieuw@example.nl', $fresh->email);
        $this->assertNull($fresh->email_verified_at);
        Mail::assertNothingQueued();
        $this->assertFalse(self::pageOf($this->send('/account/profiel/', 'GET', $session))['emailVerified']);
    }
}
