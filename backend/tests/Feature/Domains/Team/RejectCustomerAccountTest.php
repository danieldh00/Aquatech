<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * Melding: TAK-0170. A webshop customer (particulier or zakelijk, approved or with a pending business request) never uses
 * the app: the sign-in refuses the account and every back-office, portal and planner API answers 403 `customer_account`,
 * also with a session that was already open. The webshop API keeps working with the shop session, staff and admins keep
 * the app, and a guest stays a 401.
 */
final class RejectCustomerAccountTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    /** App routes a customer must never reach: back office, the old portal and the planner, reading and writing. */
    private const array APP_ROUTES = [
        ['GET', '/api/me'],
        ['GET', '/api/account/profile'],
        ['GET', '/api/portal'],
        ['GET', '/api/plans'],
        ['GET', '/api/customers'],
        ['GET', '/api/invoices'],
        ['POST', '/api/plans'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        app(Settings::class)->set('modules', ['webshop' => true]);
    }

    /**
     * Registers a shop account through the webshop API, as a real customer does, and returns its user and shop session.
     *
     * @param  'particulier'|'zakelijk'|'aanvraag'  $kind  particulier, an approved business customer, or a pending business request
     * @return array{0: User, 1: string}
     */
    private function customer(string $kind, string $email): array
    {
        $session = $this->postJson('/api/shop/account/register', [
            'form_ms' => 5000, 'name' => 'Jan Tuin', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $this->shopHeaders())->assertCreated()->json('session');
        $this->assertIsString($session);
        $customer = Customer::query()->where('email', $email)->firstOrFail();
        $customer->forceFill([
            'customer_group' => $kind === 'zakelijk' ? 'zakelijk' : 'particulier',
            'company_name' => $kind === 'particulier' ? null : 'Tuin BV',
            'business_requested_at' => $kind === 'aanvraag' ? now() : null,
        ])->save();

        return [User::query()->where('email', $email)->firstOrFail(), $session];
    }

    /**
     * @return array<string, array{0: 'particulier'|'zakelijk'|'aanvraag'}>
     */
    public static function customerKinds(): array
    {
        return ['particulier' => ['particulier'], 'zakelijk' => ['zakelijk'], 'zakelijk in aanvraag' => ['aanvraag']];
    }

    /**
     * @param  'particulier'|'zakelijk'|'aanvraag'  $kind
     */
    #[DataProvider('customerKinds')]
    public function test_a_customer_cannot_sign_in_to_the_app(string $kind): void
    {
        $this->customer($kind, 'jan@example.nl');
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/auth/login', ['email' => 'jan@example.nl', 'password' => self::PASSWORD])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', __('auth.customer_account'));
        $this->assertGuest('web');
    }

    /**
     * @param  'particulier'|'zakelijk'|'aanvraag'  $kind
     */
    #[DataProvider('customerKinds')]
    public function test_an_open_customer_session_gets_no_app_route_but_keeps_the_webshop(string $kind): void
    {
        [$user, $session] = $this->customer($kind, 'jan@example.nl');

        foreach (self::APP_ROUTES as [$method, $uri]) {
            $this->actingAs($user)->json($method, $uri)
                ->assertForbidden()
                ->assertJsonPath('code', 'customer_account')
                ->assertJsonPath('shop', '/account/');
        }

        // The webshop itself: own account and orders with the shop session, and the shop never calls the customer staff.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/shop/account', $this->shopHeaders() + ['X-Shop-Session' => $session])->assertOk()->assertJsonPath('account.staff', false);
        $this->getJson('/api/shop/account/orders', $this->shopHeaders() + ['X-Shop-Session' => $session])->assertOk();
        $this->actingAs($user)->getJson('/api/shop/staff', $this->shopHeaders())->assertOk()->assertJsonPath('staff', false);
    }

    public function test_staff_and_admin_keep_the_app_and_a_guest_gets_a_401(): void
    {
        $staff = User::factory()->withRole('installateur')->create();
        $admin = User::factory()->admin()->withTwoFactor()->create();

        $this->actingAs($staff)->getJson('/api/me')->assertOk();
        $this->actingAs($staff)->getJson('/api/plans')->assertJsonMissingPath('code');
        $this->actingAs($admin)->getJson('/api/me')->assertOk();
        $this->actingAs($admin)->getJson('/api/customers')->assertOk();
        $this->actingAs($admin)->getJson('/api/shop/staff', $this->shopHeaders())->assertOk()->assertJsonPath('staff', true);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/plans')->assertUnauthorized();
    }

    public function test_staff_still_signs_in_to_the_app(): void
    {
        User::factory()->withRole('installateur')->create(['email' => 'bram@example.com', 'password' => self::PASSWORD]);

        $this->postJson('/api/auth/login', ['email' => 'bram@example.com', 'password' => self::PASSWORD])->assertOk();
    }
}
