<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Auth\LegacyPassword;
use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\AccountLinks;
use App\Domains\Webshop\Accounts\AccountMail;
use App\Domains\Webshop\Accounts\BusinessRequestMail;
use App\Domains\Webshop\Http\Accounts\LoginController;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\MollieGateway;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderConfirmationMail;
use App\Domains\Webshop\Orders\OrderNoticeMail;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Auth\LegacyPasswordTest;
use Tests\TestCase;

/**
 * Shop accounts on the webshop API (ADR 0048): registering, confirming the address, signing in with a shop session,
 * password recovery, the own orders, guest limits and the order confirmation mail.
 */
final class ShopAccountsTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        $this->app->instance(PaymentGateway::class, new MollieGateway('test_key'));
        // The password check asks the leaked-password service; it never leaves the test.
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);
        Mail::fake();
    }

    /** Web address of the shop and a complete Graph mail account: then confirming the address is required. */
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
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function registration(array $fields = []): array
    {
        return [
            'form_ms' => 5000,
            'name' => 'Jan Tuin',
            'email' => 'Jan@Example.NL',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            ...$fields,
        ];
    }

    /** @return array<string, string> */
    private function sessionHeaders(string $session): array
    {
        return $this->shopHeaders() + ['X-Shop-Session' => $session];
    }

    public function test_the_account_routes_need_a_session_and_input_is_checked(): void
    {
        $this->getJson('/api/shop/account', $this->shopHeaders())->assertUnauthorized()->assertJsonPath('code', 'shop_session_required');
        $this->getJson('/api/shop/account', $this->sessionHeaders('sps_wrong'))->assertUnauthorized();

        $this->postJson('/api/shop/account/register', $this->registration([
            'email' => 'geen-adres', 'password_confirmation' => 'anders', 'company_name' => 'Tuin BV', 'kvk_number' => '12',
        ]), $this->shopHeaders())->assertUnprocessable()->assertJsonValidationErrors(['email', 'password', 'kvk_number']);
        $this->postJson('/api/shop/account/login', ['email' => 'x'], $this->shopHeaders())->assertUnprocessable();
    }

    public function test_without_mail_registering_signs_in_at_once_and_the_session_shows_the_account(): void
    {
        $response = $this->postJson('/api/shop/account/register', $this->registration([
            'company_name' => 'Tuin BV', 'kvk_number' => '12345678',
        ]), $this->shopHeaders())->assertCreated()
            ->assertJsonPath('pending_verification', false)
            ->assertJsonPath('account.email', 'jan@example.nl')
            ->assertJsonPath('account.customer.business_requested', true)
            // A business account is asked, never granted: the group stays particulier until staff approve.
            ->assertJsonPath('account.customer.group', 'particulier');
        $session = $response->json('session');
        $this->assertIsString($session);
        $this->assertStringStartsWith('sps_', $session);
        $this->assertSame(hash('sha256', $session), DB::table('shop_sessions')->value('token_hash'));
        $this->assertSame(1, Customer::query()->whereNotNull('user_id')->count());
        // Nobody proved this address (Melding: TAK-0652).
        $response->assertJsonPath('account.email_verified', false);
        $this->assertNull(User::query()->where('email', 'jan@example.nl')->value('email_verified_at'));

        $this->getJson('/api/shop/account', $this->sessionHeaders($session))->assertOk()->assertJsonPath('account.name', 'Jan Tuin');
        $this->postJson('/api/shop/account/register', $this->registration(), $this->shopHeaders())->assertConflict()->assertJsonPath('code', 'email_taken');

        $this->postJson('/api/shop/account/logout', [], $this->sessionHeaders($session))->assertNoContent();
        $this->getJson('/api/shop/account', $this->sessionHeaders($session))->assertUnauthorized();
        Mail::assertNothingQueued();
    }

    public function test_an_account_from_before_the_mail_worked_confirms_its_address_once_it_does(): void
    {
        $this->postJson('/api/shop/account/register', $this->registration(), $this->shopHeaders())->assertCreated()->assertJsonPath('pending_verification', false);
        $login = ['email' => 'jan@example.nl', 'password' => self::PASSWORD];
        $this->postJson('/api/shop/account/login', $login, $this->shopHeaders())->assertOk();

        $this->withMail();
        $this->postJson('/api/shop/account/login', $login, $this->shopHeaders())->assertForbidden()->assertJsonPath('code', 'email_unverified');
        Mail::assertQueued(AccountMail::class, fn (AccountMail $mail): bool => $mail->kind === AccountMail::VERIFY && $mail->hasTo('jan@example.nl'));
    }

    public function test_a_business_registration_mails_the_company_once(): void
    {
        $this->withMail();
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech Service', 'email' => 'info@aquatech.test']);
        $this->postJson('/api/shop/account/register', $this->registration(['company_name' => 'Tuin BV', 'kvk_number' => '12345678']), $this->shopHeaders())->assertCreated();
        $this->postJson('/api/shop/account/register', $this->registration(['email' => 'piet@example.nl']), $this->shopHeaders())->assertCreated();

        Mail::assertQueued(BusinessRequestMail::class, 1);
        Mail::assertQueued(BusinessRequestMail::class, fn (BusinessRequestMail $mail): bool => $mail->hasTo('info@aquatech.test') && $mail->companyName === 'Tuin BV' && $mail->hasReplyTo('jan@example.nl'));
    }

    public function test_without_a_company_address_a_business_registration_sends_no_mail(): void
    {
        $this->withMail();
        $this->postJson('/api/shop/account/register', $this->registration(['company_name' => 'Tuin BV', 'kvk_number' => '12345678']), $this->shopHeaders())->assertCreated();

        Mail::assertNotQueued(BusinessRequestMail::class);
    }

    public function test_with_mail_the_address_must_be_confirmed_before_signing_in(): void
    {
        $this->withMail();
        $this->postJson('/api/shop/account/register', $this->registration(), $this->shopHeaders())->assertCreated()
            ->assertJsonPath('pending_verification', true)->assertJsonPath('session', null);
        $url = '';
        Mail::assertQueued(AccountMail::class, function (AccountMail $mail) use (&$url): bool {
            $url = $mail->url;

            return $mail->kind === AccountMail::VERIFY && $mail->hasTo('jan@example.nl');
        });
        $this->assertStringStartsWith('https://shop.test/e-mail-bevestigen/?', $url);

        $login = ['email' => 'jan@example.nl', 'password' => self::PASSWORD];
        $this->postJson('/api/shop/account/login', $login, $this->shopHeaders())->assertForbidden()->assertJsonPath('code', 'email_unverified');

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->postJson('/api/shop/account/email/verify', [...$query, 'sig' => 'fout'], $this->shopHeaders())
            ->assertUnprocessable()->assertJsonPath('code', 'verify_invalid');
        $this->postJson('/api/shop/account/email/verify', $query, $this->shopHeaders())->assertOk();
        $this->postJson('/api/shop/account/login', $login, $this->shopHeaders())->assertOk()->assertJsonStructure(['session', 'account']);
    }

    public function test_failed_sign_ins_are_limited_per_address_and_staff_with_2fa_cannot_use_the_shop(): void
    {
        $this->postJson('/api/shop/account/register', $this->registration(), $this->shopHeaders())->assertCreated();
        for ($attempt = 0; $attempt < LoginController::MAX_FAILURES; $attempt++) {
            $this->postJson('/api/shop/account/login', ['email' => 'jan@example.nl', 'password' => 'Fout-Wachtwoord-1'], $this->shopHeaders())
                ->assertUnauthorized()->assertJsonPath('code', 'login_failed');
        }
        $this->postJson('/api/shop/account/login', ['email' => 'jan@example.nl', 'password' => self::PASSWORD], $this->shopHeaders())
            ->assertTooManyRequests();

        $admin = User::factory()->admin()->create(['password' => self::PASSWORD]);
        $this->postJson('/api/shop/account/login', ['email' => $admin->email, 'password' => self::PASSWORD], $this->shopHeaders())
            ->assertForbidden()->assertJsonPath('code', 'two_factor');
    }

    public function test_shop_staff_check_sees_staff_signed_in_to_the_app(): void
    {
        // Without an app session the answer is no.
        $this->getJson('/api/shop/staff', $this->shopHeaders())->assertOk()->assertExactJson(['staff' => false]);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin, 'web')->getJson('/api/shop/staff', $this->shopHeaders())->assertOk()->assertExactJson(['staff' => true]);
    }

    public function test_shop_staff_check_says_no_for_a_customer_role(): void
    {
        $customer = User::factory()->withRole('klant')->create();
        $this->actingAs($customer, 'web')->getJson('/api/shop/staff', $this->shopHeaders())->assertOk()->assertExactJson(['staff' => false]);
    }

    public function test_password_recovery_mails_a_link_only_for_customer_accounts_and_ends_the_sessions(): void
    {
        $this->postJson('/api/shop/account/password/forgot', ['email' => 'jan@example.nl', 'form_ms' => 5000], $this->shopHeaders())
            ->assertStatus(503)->assertJsonPath('code', 'mail_unavailable');

        $session = $this->postJson('/api/shop/account/register', $this->registration(), $this->shopHeaders())->json('session');
        $this->assertIsString($session);
        $this->withMail();
        $admin = User::factory()->admin()->create();

        // Same answer for an unknown address and for staff: nothing to learn about accounts.
        $this->postJson('/api/shop/account/password/forgot', ['email' => 'onbekend@example.nl', 'form_ms' => 5000], $this->shopHeaders())->assertOk();
        $this->postJson('/api/shop/account/password/forgot', ['email' => $admin->email, 'form_ms' => 5000], $this->shopHeaders())->assertOk();
        Mail::assertNothingQueued();

        $this->postJson('/api/shop/account/password/forgot', ['email' => 'jan@example.nl', 'form_ms' => 5000], $this->shopHeaders())->assertOk();
        $url = '';
        Mail::assertQueued(AccountMail::class, function (AccountMail $mail) use (&$url): bool {
            $url = $mail->url;

            return $mail->kind === AccountMail::RESET;
        });
        $this->assertStringStartsWith('https://shop.test/wachtwoord-herstellen/?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $new = 'Nieuw-Tuinpad-2027!';
        // A staff token from the app never works through the shop.
        $broker = Password::broker('users');
        $this->assertInstanceOf(PasswordBroker::class, $broker);
        $staffToken = $broker->createToken($admin);
        $this->postJson('/api/shop/account/password/reset', ['token' => $staffToken, 'email' => $admin->email, 'password' => $new, 'password_confirmation' => $new], $this->shopHeaders())
            ->assertUnprocessable()->assertJsonPath('code', 'reset_invalid');
        // An unknown address takes as long as any other refusal (Melding: TAK-0436).
        $start = hrtime(true);
        $this->postJson('/api/shop/account/password/reset', ['token' => 'fout', 'email' => 'onbekend@example.nl', 'password' => $new, 'password_confirmation' => $new], $this->shopHeaders())
            ->assertUnprocessable()->assertJsonPath('code', 'reset_invalid');
        $this->assertGreaterThanOrEqual(AccountLinks::RESET_MICROSECONDS * 1000, hrtime(true) - $start);
        $this->postJson('/api/shop/account/password/reset', ['token' => 'fout', 'email' => 'jan@example.nl', 'password' => $new, 'password_confirmation' => $new], $this->shopHeaders())
            ->assertUnprocessable()->assertJsonPath('code', 'reset_invalid');
        $this->postJson('/api/shop/account/password/reset', [...$query, 'password' => $new, 'password_confirmation' => $new], $this->shopHeaders())->assertOk();

        $this->getJson('/api/shop/account', $this->sessionHeaders($session))->assertUnauthorized();
        $this->postJson('/api/shop/account/login', ['email' => 'jan@example.nl', 'password' => $new], $this->shopHeaders())->assertOk();
    }

    public function test_an_account_from_the_old_app_signs_in_with_its_old_password(): void
    {
        $this->postJson('/api/shop/account/register', $this->registration(), $this->shopHeaders())->assertCreated();
        $id = User::query()->where('email', 'jan@example.nl')->value('id');
        DB::table('users')->where('id', $id)->update(['password' => LegacyPasswordTest::HASH]);

        $this->postJson('/api/shop/account/login', ['email' => 'jan@example.nl', 'password' => LegacyPasswordTest::PASSWORD], $this->shopHeaders())->assertOk();
        $this->assertFalse(LegacyPassword::isLegacy(User::query()->where('email', 'jan@example.nl')->firstOrFail()->password), 'replaced by a hash of this app');
    }

    public function test_a_signed_in_customer_orders_for_itself_and_sees_only_own_orders(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $session = $this->postJson('/api/shop/account/register', $this->registration(), $this->shopHeaders())->json('session');
        $this->assertIsString($session);
        $other = $this->customer();
        $order = [
            'customer_id' => $other->id,
            'name' => 'Jan Tuin',
            'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd',
            'shipping_excl_cents' => 595,
            'payment_method' => 'rekening',
            'lines' => [['code' => 'SPR-1', 'qty' => 1]],
        ];

        // With a session the customer comes from the session, never from the body.
        DB::table('customers')->update(['on_account_allowed' => true]);
        $id = $this->postJson('/api/shop/orders', $order, $this->sessionHeaders($session))->assertCreated()->json('order.id');
        $this->assertIsString($id);
        $own = Customer::query()->whereNotNull('user_id')->value('id');
        $this->assertIsString($own);
        $this->assertSame($own, DB::table('web_orders')->where('id', $id)->value('customer_id'));
        $this->postJson('/api/shop/orders', $order, $this->sessionHeaders('sps_wrong'))->assertUnauthorized();

        $this->getJson('/api/shop/account/orders', $this->sessionHeaders($session))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/shop/orders/'.$id, $this->sessionHeaders($session))->assertOk();
        // With a session the session decides: a customer id in the query neither opens nor closes an order.
        $this->getJson('/api/shop/orders/'.$id, $this->sessionHeaders($session))->assertOk();
        $otherSession = $this->postJson('/api/shop/account/register', $this->registration(['email' => 'piet@example.nl']), $this->shopHeaders())->json('session');
        $this->assertIsString($otherSession);
        $this->getJson('/api/shop/orders/'.$id, $this->sessionHeaders($otherSession))->assertNotFound();
        $this->getJson('/api/shop/account/orders', $this->sessionHeaders($otherSession))->assertOk()->assertJsonCount(0, 'data');

        // An order on account is confirmed at once (once the mail is set up).
        Mail::assertNotQueued(OrderConfirmationMail::class);
        $this->withMail();
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech Service', 'email' => 'info@aquatech.test']);
        // The delivery time the shop showed is kept with the order (old data.shipping.eta) and goes into both mails.
        $this->postJson('/api/shop/orders', [...$order, 'eta' => ['text' => '1-2 dagen', 'min' => 2, 'max' => 1, 'day_type' => 'calendar']], $this->sessionHeaders($session))
            ->assertUnprocessable()->assertJsonValidationErrors('eta.max');
        $eta = ['text' => '1-2 werkdagen', 'min' => 1, 'max' => 2, 'day_type' => 'working'];
        $placed = $this->postJson('/api/shop/orders', [...$order, 'eta' => $eta], $this->sessionHeaders($session))->assertCreated();
        $this->assertEquals($eta, $placed->json('order.eta'));
        // The text of the old shop: on account, the legal withdrawal text at the bottom, no personal link for an
        // account, replies to the company; and a notice of the new order to the company address.
        Mail::assertQueued(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->hasTo('jan@example.nl') && ! $mail->paid
            && $mail->url === null && $mail->hasReplyTo('info@aquatech.test')
            && str_starts_with($mail->mailSubject, 'Bevestiging van je bestelling ')
            && str_contains(implode("\n", $mail->paragraphs), 'Je bestelling gaat op rekening')
            && in_array('Leverbaar in 1-2 werkdagen. Dit is een indicatie en geen toezegging: we zijn afhankelijk van externe partijen.', $mail->paragraphs, true)
            && str_starts_with((string) array_last($mail->paragraphs), 'Als consument kun je binnen 14 dagen na ontvangst herroepen: log in'));
        Mail::assertQueued(OrderNoticeMail::class, fn (OrderNoticeMail $mail): bool => $mail->hasTo('info@aquatech.test')
            && str_starts_with($mail->mailSubject, 'Nieuwe webshopbestelling ')
            && str_contains($mail->paragraphs[0], '(jan@example.nl).')
            && str_starts_with((string) array_last($mail->paragraphs), 'Aan de klant doorgegeven: Leverbaar in 1-2 werkdagen.'));
    }

    public function test_a_customer_changes_an_open_order_only_while_staff_allows_it_and_never_another_one(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $this->shopArticle('SPR-2', 500);
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech Service', 'email' => 'info@aquatech.test']);
        $session = $this->postJson('/api/shop/account/register', $this->registration(), $this->shopHeaders())->json('session');
        $this->assertIsString($session);
        $order = [
            'customer_id' => null, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd', 'shipping_excl_cents' => 595, 'payment_method' => 'rekening',
            'lines' => [['code' => 'SPR-1', 'qty' => 1]],
        ];
        DB::table('customers')->update(['on_account_allowed' => true]);
        $id = $this->postJson('/api/shop/orders', $order, $this->sessionHeaders($session))->assertCreated()->json('order.id');
        $this->assertIsString($id);
        $line = DB::table('web_order_lines')->where('web_order_id', $id)->value('id');

        $shown = $this->getJson('/api/shop/orders/'.$id, $this->sessionHeaders($session))->assertOk();
        $this->assertTrue($shown->json('order.edit.allowed'));
        $this->assertTrue($shown->json('order.edit.full'));

        $add = ['changes' => [['op' => 'add', 'code' => 'SPR-2', 'qty' => 2, 'unit_excl_cents' => 1]]];
        $this->postJson('/api/shop/account/orders/'.$id.'/changes', $add, $this->shopHeaders())->assertUnauthorized();
        $otherSession = $this->postJson('/api/shop/account/register', $this->registration(['email' => 'piet@example.nl']), $this->shopHeaders())->json('session');
        $this->assertIsString($otherSession);
        $this->postJson('/api/shop/account/orders/'.$id.'/changes', $add, $this->sessionHeaders($otherSession))->assertNotFound();

        Mail::fake();
        $this->postJson('/api/shop/account/orders/'.$id.'/changes', $add, $this->sessionHeaders($session))->assertOk();
        // The price of an added line comes from the shop, never from the customer.
        $this->assertSame(500, DB::table('web_order_lines')->where('web_order_id', $id)->where('code', 'SPR-2')->value('unit_excl_cents'));
        $this->assertSame('klant', DB::table('web_order_changes')->where('web_order_id', $id)->value('actor_kind'));
        Mail::assertQueued(OrderNoticeMail::class, fn (OrderNoticeMail $mail): bool => $mail->hasTo('info@aquatech.test') && str_contains($mail->mailSubject, 'wijzigde'));

        $this->postJson('/api/shop/account/orders/'.$id.'/changes', ['changes' => [['op' => 'qty', 'line_id' => $line, 'qty' => 3]]], $this->sessionHeaders($session))->assertOk();
        $this->assertSame(3, DB::table('web_order_lines')->where('id', $line)->value('qty'));

        DB::table('web_orders')->where('id', $id)->update(['customer_edit_allowed' => false]);
        $this->postJson('/api/shop/account/orders/'.$id.'/changes', $add, $this->sessionHeaders($session))->assertForbidden()->assertJsonPath('code', 'customer_edit_locked');
        $this->assertFalse($this->getJson('/api/shop/orders/'.$id, $this->sessionHeaders($session))->json('order.edit.allowed'));
        // A shipped order cannot be edited by the customer, even when staff once allowed it.
        DB::table('web_orders')->where('id', $id)->update(['customer_edit_allowed' => true, 'status' => WebOrder::SHIPPED]);
        $this->assertFalse($this->getJson('/api/shop/orders/'.$id, $this->sessionHeaders($session))->json('order.edit.allowed'));
        $this->postJson('/api/shop/account/orders/'.$id.'/changes', $add, $this->sessionHeaders($session))->assertStatus(409);
    }

    public function test_on_a_paid_order_a_customer_can_only_add_or_raise_a_quantity_and_the_difference_is_priced_today(): void
    {
        $this->shopArticle('SPR-1', 1000, ['weight_grams' => 100]);
        $session = $this->postJson('/api/shop/account/register', $this->registration(), $this->shopHeaders())->json('session');
        $this->assertIsString($session);
        $order = [
            'customer_id' => null, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd', 'shipping_excl_cents' => 595, 'payment_method' => 'rekening',
            'lines' => [['code' => 'SPR-1', 'qty' => 2]],
        ];
        DB::table('customers')->update(['on_account_allowed' => true]);
        $id = $this->postJson('/api/shop/orders', $order, $this->sessionHeaders($session))->assertCreated()->json('order.id');
        $this->assertIsString($id);
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald', 'paid_at' => now()]);
        $line = DB::table('web_order_lines')->where('web_order_id', $id)->value('id');
        $url = '/api/shop/account/orders/'.$id.'/changes';

        // A higher quantity becomes an added line with the difference, at the price of today; the original line stays.
        $this->postJson($url, ['changes' => [['op' => 'qty', 'line_id' => $line, 'qty' => 5]]], $this->sessionHeaders($session))->assertOk();
        $this->assertSame(2, DB::table('web_order_lines')->where('id', $line)->value('qty'));
        $this->assertSame(3, DB::table('web_order_lines')->where('web_order_id', $id)->where('id', '!=', $line)->value('qty'));
        // The same request again (double click, retry) adds nothing: the target is 5 in total.
        $this->postJson($url, ['changes' => [['op' => 'qty', 'line_id' => $line, 'qty' => 5]]], $this->sessionHeaders($session))->assertOk();
        $this->assertSame(2, DB::table('web_order_lines')->where('web_order_id', $id)->count());
        $this->assertSame(1, DB::table('web_order_changes')->where('web_order_id', $id)->count());

        // Two lines with the same code: raising the second one counts its own quantity only.
        $this->postJson($url, ['changes' => [['op' => 'add', 'code' => 'SPR-1', 'qty' => 3]]], $this->sessionHeaders($session))->assertOk();
        $second = DB::table('web_order_lines')->where('web_order_id', $id)->where('qty', 3)->orderByDesc('position')->value('id');
        $this->postJson($url, ['changes' => [['op' => 'qty', 'line_id' => $second, 'qty' => 4]]], $this->sessionHeaders($session))->assertOk();
        $this->postJson($url, ['changes' => [['op' => 'qty', 'line_id' => $second, 'qty' => 4]]], $this->sessionHeaders($session))->assertOk();
        $this->assertSame(4, DB::table('web_order_lines')->where('web_order_id', $id)->count());

        $this->postJson($url, ['changes' => [['op' => 'qty', 'line_id' => $line, 'qty' => 1]]], $this->sessionHeaders($session))->assertStatus(409)->assertJsonPath('code', 'order_paid');
        $this->postJson($url, ['changes' => [['op' => 'remove', 'line_id' => $line]]], $this->sessionHeaders($session))->assertStatus(409)->assertJsonPath('code', 'order_paid');
    }

    public function test_guests_are_limited_per_address(): void
    {
        $this->shopArticle('SPR-1', 1000);
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        $order = [
            'customer_id' => null,
            'name' => 'Gast',
            'email' => 'gast@example.nl',
            'address' => ['name' => 'Gast', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd',
            'shipping_excl_cents' => 595,
            'payment_method' => 'online',
            'lines' => [['code' => 'SPR-1', 'qty' => 1]],
        ];
        $this->postJson('/api/shop/orders', $order, $this->shopHeaders())->assertCreated();
        $this->postJson('/api/shop/orders', $order, $this->shopHeaders())->assertCreated();
        // Capitals do not make it another address.
        $this->postJson('/api/shop/orders', [...$order, 'email' => 'Gast@Example.NL'], $this->shopHeaders())->assertConflict()->assertJsonPath('code', 'guest_open_orders');

        DB::table('web_orders')->update(['pay_status' => 'verlopen']);
        $this->postJson('/api/shop/orders', $order, $this->shopHeaders())->assertCreated();
        DB::table('web_orders')->update(['pay_status' => 'verlopen']);
        $this->postJson('/api/shop/orders', $order, $this->shopHeaders())->assertTooManyRequests()->assertJsonPath('code', 'guest_limit');
        $this->postJson('/api/shop/orders', [...$order, 'email' => 'ander@example.nl'], $this->shopHeaders())->assertCreated();
        // Online orders are confirmed only once paid.
        Mail::assertNotQueued(OrderConfirmationMail::class);
    }

    public function test_the_mails_render_with_escaped_values(): void
    {
        $order = (new OrderConfirmationMail('WEB-2026-0001', true, 'Bevestiging van je bestelling WEB-2026-0001', ['Beste <b>Jan</b>,', "Bekijk je bestelling:\nhttps://shop.test/bestelling/x/?k=a&b"]))->render();
        $this->assertStringContainsString('Bekijk je bestelling:<br>https://shop.test', $order);
        $this->assertStringContainsString('&lt;b&gt;Jan&lt;/b&gt;', $order);
        $this->assertStringContainsString('?k=a&amp;b', $order);

        $account = (new AccountMail(AccountMail::RESET, 'Jan', 'https://shop.test/wachtwoord-herstellen/?token=t'))->render();
        $this->assertStringContainsString('https://shop.test/wachtwoord-herstellen/?token=t', $account);
    }
}
