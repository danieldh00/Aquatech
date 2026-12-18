<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Settings\Spam\CaptchaSettings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Spam guard on the shop routes (ADR 0121): the Node shop must relay the honeypot and the fill time on register, forgot
 * password and guest checkout (TAK-0063); the captcha token only when it has one (the shop checks its own captcha).
 * Nothing is created on a refusal.
 */
final class ShopSpamTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function registration(array $fields = []): array
    {
        return ['name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, ...$fields];
    }

    public function test_registering_needs_the_fill_time_but_not_the_captcha_token(): void
    {
        $this->postJson('/api/shop/account/register', $this->registration(), $this->shopHeaders())->assertUnprocessable()->assertJsonPath('code', 'too_fast');
        $this->assertFalse(User::query()->where('email', 'jan@example.nl')->exists());
        $this->postJson('/api/shop/account/register', $this->registration(['website' => '', 'form_ms' => 5000]), $this->shopHeaders())->assertCreated();
    }

    public function test_forgot_password_and_guest_checkout_need_the_fill_time_too(): void
    {
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->shopArticle('SPR-1', 1000);
        $this->postJson('/api/shop/account/password/forgot', ['email' => 'jan@example.nl'], $this->shopHeaders())->assertUnprocessable()->assertJsonPath('code', 'too_fast');
        $this->postJson('/api/shop/account/password/forgot', ['email' => 'jan@example.nl', 'website' => '', 'form_ms' => 5000], $this->shopHeaders())
            ->assertStatus(503); // Past the spam guard: this test has no mail settings, so the shop cannot mail.

        $order = [
            'customer_id' => null, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071aa', 'city' => 'Nunspeet', 'country' => 'nl'],
            'shipping_method' => 'dpd', 'shipping_excl_cents' => 595, 'payment_method' => 'online', 'lines' => [['code' => 'SPR-1', 'qty' => 1]],
        ];
        $this->postJson('/api/shop/orders', $order, $this->shopHeaders())->assertUnprocessable()->assertJsonPath('code', 'too_fast');
        $this->assertSame(0, DB::table('web_orders')->count());
    }

    public function test_honeypot_and_fill_time_refuse_without_creating_an_account(): void
    {
        $this->postJson('/api/shop/account/register', $this->registration(['website' => 'x', 'form_ms' => 5000]), $this->shopHeaders())->assertUnprocessable()->assertJsonPath('code', 'spam');
        $this->postJson('/api/shop/account/register', $this->registration(['form_ms' => 400]), $this->shopHeaders())->assertUnprocessable()->assertJsonPath('code', 'too_fast');
        $this->postJson('/api/shop/account/password/forgot', ['email' => 'jan@example.nl', 'website' => 'x'], $this->shopHeaders())->assertUnprocessable();
        $this->assertFalse(User::query()->where('email', 'jan@example.nl')->exists());

        $this->postJson('/api/shop/account/register', $this->registration(['form_ms' => 8000]), $this->shopHeaders())->assertCreated();
    }

    public function test_a_business_request_needs_the_fill_time_and_an_empty_honeypot(): void
    {
        $session = $this->postJson('/api/shop/account/register', $this->registration(['form_ms' => 5000]), $this->shopHeaders())->assertCreated()->json('session');
        $this->assertIsString($session);
        $headers = $this->shopHeaders() + ['X-Shop-Session' => $session];
        $business = ['company_name' => 'Tuin BV', 'kvk_number' => '12345678'];

        $this->postJson('/api/shop/account/business-request', $business, $headers)->assertUnprocessable()->assertJsonPath('code', 'too_fast');
        $this->postJson('/api/shop/account/business-request', $business + ['website' => 'x', 'form_ms' => 5000], $headers)->assertUnprocessable()->assertJsonPath('code', 'spam');
        $this->assertNull(Customer::query()->where('email', 'jan@example.nl')->value('business_requested_at'));

        $this->postJson('/api/shop/account/business-request', $business + ['website' => '', 'form_ms' => 5000], $headers)->assertOk();
        $this->assertNotNull(Customer::query()->where('email', 'jan@example.nl')->value('business_requested_at'));
    }

    public function test_a_relayed_captcha_token_is_checked(): void
    {
        app(CaptchaSettings::class)->save(['enabled' => true, 'provider' => 'turnstile', 'site_key' => '0x4AAAAAAAAAAAAAAAAAAAAA', 'min_score' => 0.5, 'on_unreachable' => 'allow'], 'geheime-sleutel-van-de-captcha-0123');
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

        $this->postJson('/api/shop/account/register', $this->registration(['form_ms' => 5000, 'captcha_token' => 'nep']), $this->shopHeaders())
            ->assertBadRequest()->assertJsonPath('code', 'captcha_failed');
        $this->assertFalse(User::query()->where('email', 'jan@example.nl')->exists());
    }

    public function test_a_guest_order_with_a_filled_honeypot_is_not_placed(): void
    {
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->shopArticle('SPR-1', 1000);
        $order = [
            'customer_id' => null, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071aa', 'city' => 'Nunspeet', 'country' => 'nl'],
            'form_ms' => 5000, 'shipping_method' => 'dpd', 'shipping_excl_cents' => 595, 'payment_method' => 'online', 'lines' => [['code' => 'SPR-1', 'qty' => 1]],
            'website' => 'http://spam.example',
        ];
        $this->postJson('/api/shop/orders', $order, $this->shopHeaders())->assertUnprocessable()->assertJsonPath('code', 'spam');
        $this->assertSame(0, DB::table('web_orders')->count());
    }
}
