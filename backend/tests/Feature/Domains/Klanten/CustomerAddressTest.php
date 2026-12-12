<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Klanten\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesPdok;
use Tests\TestCase;

final class CustomerAddressTest extends TestCase
{
    use FakesPdok;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
        $this->actingAs(User::factory()->withRole('installateur')->create());
    }

    public function test_exact_bag_address_is_accepted(): void
    {
        $this->postJson('/api/customers', $this->input(['address' => "Hoofdstraat 1\n8071 AB Nunspeet"]))->assertCreated();
    }

    public function test_address_that_is_not_in_the_bag_gives_422(): void
    {
        $this->postJson('/api/customers', $this->input(['address' => "Nergens 9\n6000 AA Niemandsland"]))
            ->assertUnprocessable()->assertJsonValidationErrors('address');
        $this->postJson('/api/customers', $this->input(['address' => "Hoofdstraat 12\n8071 AB Nunspeet"]))
            ->assertUnprocessable()->assertJsonValidationErrors('address');
    }

    public function test_pdok_down_gives_422_with_a_readable_message(): void
    {
        $this->pdokDown = true;

        $this->postJson('/api/customers', $this->input(['address' => "Hoofdstraat 1\n8071 AB Nunspeet"]))
            ->assertUnprocessable()->assertJsonValidationErrors('address');
    }

    public function test_unchanged_stored_address_stays_valid_when_pdok_is_down(): void
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jan', 'address' => "Oude weg 3\n1234 AB Nergens"])->save();
        $this->pdokDown = true;

        $this->putJson('/api/customers/'.$customer->id, $this->input(['name' => 'Jan Jansen', 'address' => "Oude weg 3\n1234 AB Nergens"]))->assertOk();
    }

    public function test_empty_address_is_allowed(): void
    {
        $this->postJson('/api/customers', $this->input(['address' => '']))->assertCreated();
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function input(array $fields): array
    {
        return [
            'name' => 'Jan', 'email' => null, 'phone' => null, 'address' => null, 'customer_group' => 'particulier',
            'company_name' => null, 'kvk_number' => null, 'vat_number' => null, 'payment_days' => null,
            'document_language' => 'nl', 'wholesale' => false, 'wholesale_discount_bp' => 0, 'reminders_off' => false,
            ...$fields,
        ];
    }
}
