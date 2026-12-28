<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Webshop\Accounts\ShopProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * What a customer changes in "Mijn profiel" also goes to the customer card, because quotes, invoices and reminders use
 * the address on that card (Melding: TAK-0533).
 */
final class ShopProfileCustomerCardTest extends TestCase
{
    use RefreshDatabase, WebshopOn;

    public function test_a_new_address_goes_to_the_card_with_and_without_a_confirmation_mail(): void
    {
        [$user, $customer] = $this->account();

        $this->assertFalse($this->profile()->requestEmailChange($user, 'nieuw@example.nl'), 'no mail set up: the address changes at once');
        $this->assertSame('nieuw@example.nl', $customer->refresh()->email);

        $this->assertTrue($this->profile()->confirmEmailChange($user->refresh(), 'bevestigd@example.nl'));
        $this->assertSame('bevestigd@example.nl', $customer->refresh()->email);
        $this->assertSame('bevestigd@example.nl', $user->refresh()->email);
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop.email_changed', 'user_id' => $user->id]);
    }

    public function test_an_address_on_another_card_is_refused(): void
    {
        [$user, $customer] = $this->account();
        $other = new Customer;
        $other->forceFill(['name' => 'Buur', 'email' => 'Buur@example.nl'])->save();

        $this->assertTrue($this->profile()->emailTaken($user, 'buur@example.nl'));
        $this->assertFalse($this->profile()->confirmEmailChange($user, 'buur@example.nl'));
        $this->assertSame('jan@example.nl', $user->refresh()->email);
        $this->assertSame('jan@example.nl', $customer->refresh()->email);
    }

    public function test_name_and_phone_go_to_the_card_and_only_what_changed(): void
    {
        [$user, $customer] = $this->account();
        $customer->forceFill(['phone' => '0341 111111'])->save();

        $this->profile()->saveDetails($user, 'Jan de Tuin', null);
        $this->assertSame(['Jan de Tuin', '0341 111111'], [$customer->refresh()->name, $customer->phone]);

        $this->profile()->saveDetails($user, 'Jan de Tuin', '0341 222222');
        $this->assertSame('0341 222222', $customer->refresh()->phone);
    }

    private function profile(): ShopProfile
    {
        return app(ShopProfile::class);
    }

    /** @return array{0: User, 1: Customer} */
    private function account(): array
    {
        $user = User::factory()->withRole('klant')->create(['name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'phone' => null]);
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'user_id' => $user->id])->save();

        return [$user, $customer];
    }
}
