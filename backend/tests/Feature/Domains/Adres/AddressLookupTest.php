<?php

namespace Tests\Feature\Domains\Adres;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesPdok;
use Tests\TestCase;

final class AddressLookupTest extends TestCase
{
    use FakesPdok, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->fakePdok();
    }

    public function test_lookup_needs_sign_in(): void
    {
        $this->getJson('/api/address-lookup?postcode=8071AB&house_number=1')->assertUnauthorized();
    }

    public function test_every_signed_in_user_may_look_up(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->getJson('/api/address-lookup?postcode=8071AB&house_number=1')->assertOk();
    }

    public function test_invalid_input_gives_422(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->getJson('/api/address-lookup')->assertUnprocessable()->assertJsonValidationErrors(['postcode', 'house_number']);
        $this->getJson('/api/address-lookup?postcode=1234SA&house_number=1')->assertUnprocessable()->assertJsonValidationErrors('postcode');
        $this->getJson('/api/address-lookup?postcode=8071AB&house_number=abc')->assertUnprocessable()->assertJsonValidationErrors('house_number');
        $this->getJson('/api/address-lookup?postcode[]=1&house_number=1')->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_finds_an_address_and_writes_it_the_way_the_bag_does(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->getJson('/api/address-lookup?postcode=8071%20ab&house_number=1')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson([
                'found' => true, 'street' => 'Hoofdstraat', 'house_number' => '1', 'suffix' => '', 'postcode' => '8071 AB', 'city' => 'Nunspeet',
                'text' => "Hoofdstraat 1\n8071 AB Nunspeet",
            ]);
    }

    public function test_addition_is_needed_when_the_bag_only_has_additions(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->getJson('/api/address-lookup?postcode=8071AB&house_number=12')->assertOk()->assertJsonPath('found', false);
        $this->getJson('/api/address-lookup?postcode=8071AB&house_number=12&suffix=a')->assertOk()
            ->assertJsonPath('found', true)->assertJsonPath('text', "Hoofdstraat 12A\n8071 AB Nunspeet");
        $this->getJson('/api/address-lookup?postcode=8071AB&house_number=12&suffix=C')->assertOk()->assertJsonPath('found', false);
    }

    public function test_unknown_address_is_not_found(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->getJson('/api/address-lookup?postcode=6000AA&house_number=9')->assertOk()->assertJsonPath('found', false)->assertJsonStructure(['message']);
    }

    public function test_pdok_down_gives_503(): void
    {
        $this->pdokDown = true;
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->getJson('/api/address-lookup?postcode=8071AB&house_number=1')->assertStatus(503)->assertJsonStructure(['message']);
    }

    public function test_answers_are_remembered(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->getJson('/api/address-lookup?postcode=8071AB&house_number=1')->assertOk();
        $this->getJson('/api/address-lookup?postcode=8071AB&house_number=1&suffix=')->assertOk();

        Http::assertSentCount(1);
    }
}
