<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\AccountMail;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Melding: TAK-0152. Registering in the shop with the address of a customer staff made or imported earlier gave
 * "Server Error": the second customer broke the unique address of customers. Now that customer gets its own set-password
 * mail (never the registrant's account or password), otherwise a Dutch refusal; a shop error is never a bare "Server Error".
 */
final class ShopRegisterExistingCustomerTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);
        Mail::fake();
    }

    /** Web address of the shop and a Graph mail account: confirming the address is required. */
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
     * A business registration with KvK number and without VAT number, as in the melding.
     *
     * @return array<string, mixed>
     */
    private function businessRegistration(string $email = 'Info@Tuinen.example'): array
    {
        return [
            'form_ms' => 5000, 'name' => 'Piet Tuin', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
            'company_name' => 'Tuinen BV', 'kvk_number' => '42078800', 'vat_number' => null,
        ];
    }

    private function existingCustomer(string $email = 'info@tuinen.example'): Customer
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'P. Tuin', 'email' => $email, 'phone' => '0612345678'])->save();

        return $customer;
    }

    public function test_a_business_registration_without_vat_number_creates_the_account(): void
    {
        $this->postJson('/api/shop/account/register', $this->businessRegistration(), $this->shopHeaders())->assertCreated()
            ->assertJsonPath('account.customer.business_requested', true);
        $this->postJson('/api/shop/account/register', [...$this->businessRegistration('prive@tuinen.example'), 'company_name' => null, 'kvk_number' => null], $this->shopHeaders())
            ->assertCreated()->assertJsonPath('account.customer.business_requested', false);
        $this->assertSame(2, Customer::query()->whereNotNull('user_id')->count());
    }

    public function test_with_mail_the_existing_customer_gets_its_own_set_password_mail(): void
    {
        $this->withMail();
        $customer = $this->existingCustomer();

        $this->postJson('/api/shop/account/register', $this->businessRegistration(), $this->shopHeaders())->assertConflict()
            ->assertJsonPath('code', 'customer_invited')->assertJsonPath('message', __('webshop.customer_invited'));

        $customer->refresh();
        $user = User::query()->where('email', 'info@tuinen.example')->firstOrFail();
        $this->assertSame($user->id, $customer->user_id);
        $this->assertSame(1, Customer::query()->count());
        // The registrant's password and details are discarded: only the owner of the mailbox can set a password.
        $this->assertFalse(Hash::check(self::PASSWORD, $user->password));
        $this->assertTrue($user->must_change_password);
        $this->assertSame('P. Tuin', $user->name);
        $this->assertNull($customer->company_name);
        $this->assertNull($customer->business_requested_at);
        Mail::assertQueued(AccountMail::class, static fn (AccountMail $mail): bool => $mail->hasTo('info@tuinen.example'));

        // A second attempt finds the account: no new mail, the usual refusal.
        $this->postJson('/api/shop/account/register', $this->businessRegistration(), $this->shopHeaders())->assertConflict()
            ->assertJsonPath('code', 'email_taken');
        Mail::assertQueuedCount(1);
    }

    public function test_without_confirmation_the_existing_customer_is_never_linked(): void
    {
        $customer = $this->existingCustomer();

        $this->postJson('/api/shop/account/register', $this->businessRegistration(), $this->shopHeaders())->assertConflict()
            ->assertJsonPath('code', 'customer_exists')->assertJsonPath('message', __('webshop.customer_exists'));

        $this->assertNull($customer->refresh()->user_id);
        $this->assertFalse(User::query()->where('email', 'info@tuinen.example')->exists());
    }

    public function test_a_shop_error_is_a_dutch_message_not_server_error(): void
    {
        config(['app.debug' => false]);
        $this->app->bind(ShopCustomers::class, static fn (): never => throw new RuntimeException('test'));

        $response = $this->postJson('/api/shop/account/register', $this->businessRegistration(), $this->shopHeaders());

        $response->assertStatus(500)->assertJsonPath('code', 'server_error')->assertJsonPath('message', __('webshop.server_error'));
    }
}
