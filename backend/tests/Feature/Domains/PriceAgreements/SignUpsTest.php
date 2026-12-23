<?php

namespace Tests\Feature\Domains\PriceAgreements;

use App\Domains\Audit\AuditEntry;
use App\Domains\Klanten\BusinessRequested;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\VatChecker;
use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\SignUps;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\BusinessDecisionMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\Support\RecordsApiContract;
use Tests\TestCase;

/**
 * Klanten > Nieuwe aanmeldingen (ADR 0150, Melding: TAK-0043): a business sign-up gets its VIES check in the
 * background, but even a valid number keeps the normal price; staff places every sign-up with one choice.
 */
final class SignUpsTest extends TestCase
{
    use RecordsApiContract, RefreshDatabase, WebshopTestHelpers;

    private string $vies = 'geldig';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::fake([VatChecker::URL => fn () => $this->vies === 'down'
            ? Http::response('', 503)
            : Http::response(['valid' => $this->vies === 'geldig', 'name' => 'Groen BV'])]);
    }

    private function signUp(string $vatNumber, string $email = 'groen@example.nl'): Customer
    {
        return $this->customer('particulier', ['email' => $email, 'company_name' => 'Groen BV', 'kvk_number' => '12345678', 'vat_number' => $vatNumber, 'business_requested_at' => now()]);
    }

    public function test_routes_need_login_and_beheer(): void
    {
        $customer = $this->signUp('NL001234567B01');
        $this->getJson('/api/price-agreements/sign-ups')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/price-agreements/sign-ups')->assertForbidden();
        $this->postJson("/api/price-agreements/sign-ups/{$customer->id}", ['price_group_id' => null])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/price-agreements/sign-ups/'.Str::uuid(), ['price_group_id' => null])->assertNotFound();
        $this->postJson("/api/price-agreements/sign-ups/{$customer->id}", ['price_group_id' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('price_group_id');
        $this->postJson("/api/price-agreements/sign-ups/{$customer->id}", ['price_group_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('price_group_id');
        $this->postJson("/api/price-agreements/sign-ups/{$customer->id}", [])->assertUnprocessable();
    }

    public function test_valid_vat_places_the_sign_up_in_basis_and_staff_confirms(): void
    {
        $valid = $this->signUp('NL001234567B01');
        BusinessRequested::dispatch($valid->id);
        $this->vies = 'ongeldig';
        $invalid = $this->signUp('NL009999999B01', 'jansen@example.nl');
        BusinessRequested::dispatch($invalid->id);

        $this->assertTrue(PriceGroup::query()->where('name', 'Basis')->exists());
        $valid->refresh();
        // A valid (but public) VAT number alone never grants business prices.
        $this->assertSame('particulier', $valid->customer_group);
        $this->assertNull($valid->price_group_id);
        $this->assertSame('geldig', $valid->vat_status);
        $this->assertNotNull($valid->business_requested_at);
        $this->assertSame('particulier', $invalid->refresh()->customer_group);
        $this->assertSame('ongeldig', $invalid->vat_status);
        $this->assertTrue(AuditEntry::query()->where('event', 'prijsafspraken.aanmelding_gecontroleerd')->exists());

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/price-agreements/sign-ups')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $valid->id)->assertJsonPath('data.0.price_group_id', null)->assertJsonPath('data.0.vat_status', 'geldig')
            ->assertJsonPath('data.1.customer_group', 'particulier')
            ->assertJsonPath('groups.0.name', 'Basis');

        $settings = app(Settings::class);
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
        $installer = PriceGroup::query()->where('name', 'Installateur S')->firstOrFail();
        $this->postJson("/api/price-agreements/sign-ups/{$invalid->id}", ['price_group_id' => $installer->id])->assertOk()->assertJsonCount(1, 'data');
        $invalid->refresh();
        $this->assertSame('zakelijk', $invalid->customer_group);
        $this->assertSame($installer->id, $invalid->price_group_id);
        $this->assertNull($invalid->business_requested_at);
        Mail::assertQueued(BusinessDecisionMail::class, fn (BusinessDecisionMail $mail): bool => $mail->hasTo('jansen@example.nl') && $mail->approved);

        // A placed sign-up is closed.
        $this->postJson("/api/price-agreements/sign-ups/{$invalid->id}", ['price_group_id' => null])->assertConflict()->assertJsonPath('code', 'sign_up_closed');
        // A stale model (second click of a double click) closes nothing twice: no second mail or audit row.
        $stale = $invalid->replicate()->forceFill(['id' => $invalid->id, 'business_requested_at' => now()]);
        $this->assertFalse(app(SignUps::class)->assign($stale, null, User::query()->firstOrFail()->id));
        Mail::assertQueuedCount(1);
        $this->assertSame(1, AuditEntry::query()->where('event', 'prijsafspraken.aanmelding_ingedeeld')->count());
        $this->assertSame($installer->id, $invalid->refresh()->price_group_id);
    }

    public function test_placing_a_sign_up_in_a_wholesale_group_marks_the_customer_wholesale(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $wholesale = PriceGroup::query()->where('name', 'Groothandel')->firstOrFail();
        $basis = PriceGroup::query()->where('name', 'Basis')->firstOrFail();
        $first = $this->signUp('NL001234567B01');
        $second = $this->signUp('NL009999999B01', 'jansen@example.nl');

        $this->postJson("/api/price-agreements/sign-ups/{$first->id}", ['price_group_id' => $wholesale->id])->assertOk();
        $this->postJson("/api/price-agreements/sign-ups/{$second->id}", ['price_group_id' => $basis->id])->assertOk();

        $this->assertTrue($first->refresh()->wholesale);
        $this->assertFalse($second->refresh()->wholesale);
    }

    public function test_vies_down_keeps_the_normal_price(): void
    {
        $this->vies = 'down';
        $customer = $this->signUp('NL001234567B01');
        BusinessRequested::dispatch($customer->id);

        $customer->refresh();
        $this->assertSame('particulier', $customer->customer_group);
        $this->assertNull($customer->price_group_id);
        $this->assertSame('onbereikbaar', $customer->vat_status);
    }

    public function test_contract_of_the_sign_ups_with_and_without_contact_details(): void
    {
        $this->signUp('NL001234567B01');

        $this->actingAs(User::factory()->admin()->create());
        $this->assertContract('sign-ups-admin', $this->getJson('/api/price-agreements/sign-ups'));
        $this->actingAs(User::factory()->withRights('instellingen.volledig')->withTwoFactor()->create());
        $this->assertContract('sign-ups-no-contact', $this->getJson('/api/price-agreements/sign-ups')->assertJsonMissingPath('data.0.email'));
    }
}
