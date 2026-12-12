<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\VatNumber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class VatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_numbers_are_normalised_and_checked_on_format(): void
    {
        $this->assertSame('NL123456789B01', VatNumber::normalize(' nl.123 456-789b01'));
        $this->assertTrue(VatNumber::isValid('NL123456789B01'));
        $this->assertTrue(VatNumber::isValid('BE0123456789'));
        $this->assertFalse(VatNumber::isValid('NL123'));
        $this->assertFalse(VatNumber::isValid('US123456789'));
    }

    public function test_lookup_needs_sign_in_and_the_right_and_a_valid_number(): void
    {
        $this->getJson('/api/customers/vat-lookup?vat_number=BE0123456789')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create())
            ->getJson('/api/customers/vat-lookup?vat_number=BE0123456789')->assertForbidden();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/customers/vat-lookup')->assertUnprocessable()->assertJsonValidationErrors('vat_number');
        $this->getJson('/api/customers/vat-lookup?vat_number=XX1')->assertUnprocessable()->assertJsonValidationErrors('vat_number');
    }

    public function test_lookup_gives_status_and_name_and_writes_nothing(): void
    {
        Http::fake(['ec.europa.eu/*' => Http::response(['valid' => true, 'name' => "TUIN\nBV"])]);

        $this->actingAs(User::factory()->withRole('installateur')->create())
            ->getJson('/api/customers/vat-lookup?vat_number=be0123456789')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('vat_number', 'BE0123456789')
            ->assertJsonPath('status', 'geldig')
            ->assertJsonPath('name', 'TUIN BV');
        $this->assertSame(0, Customer::query()->count());
    }

    public function test_vies_down_is_unreachable_not_an_error(): void
    {
        Http::fake(['ec.europa.eu/*' => Http::response('storing', 503)]);
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->getJson('/api/customers/vat-lookup?vat_number=BE0123456789')->assertOk()->assertJsonPath('status', 'onbereikbaar');

        Http::fake(['ec.europa.eu/*' => Http::response(['valid' => true, 'name' => '---'])]);
        $this->getJson('/api/customers/vat-lookup?vat_number=BE0123456789')->assertOk()->assertJsonPath('name', null);
    }

    public function test_check_of_a_stored_number(): void
    {
        Http::fake(['ec.europa.eu/*' => Http::response(['valid' => true, 'name' => 'TUIN BV'])]);
        $without = new Customer;
        $without->forceFill(['name' => 'Zonder'])->save();
        $with = new Customer;
        $with->forceFill(['name' => 'Met', 'vat_number' => 'BE0123456789'])->save();
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->postJson('/api/customers/'.(string) Str::uuid().'/vat-check')->assertNotFound();
        $this->postJson('/api/customers/'.$without->id.'/vat-check')->assertUnprocessable()->assertJsonValidationErrors('vat_number');
        $this->postJson('/api/customers/'.$with->id.'/vat-check')->assertOk()
            ->assertJsonPath('customer.vat_check.status', 'geldig')
            ->assertJsonPath('customer.vat_check.name', 'TUIN BV');
    }
}
